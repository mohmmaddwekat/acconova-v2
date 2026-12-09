<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceSavingsEntry;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\LedgerPostingService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceSavingsController extends Controller
{
    private function organization(): int
    {
        return (int) app(TenantContext::class)->id();
    }

    private function currency(): string
    {
        return strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }

    private function groups()
    {
        return DB::table('finance_savings_groups')->where('organization_id', $this->organization());
    }

    private function entries()
    {
        return DB::table('finance_savings_entries')->where('organization_id', $this->organization());
    }

    private function canManage(Request $request): bool
    {
        return FinanceAuthorization::allows($request->user(), 'finance.cash.receive')
            && FinanceAuthorization::allows($request->user(), 'finance.cash.pay');
    }

    private function authorizeAccess(Request $request, bool $manage = false): void
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        abort_if($manage && ! $this->canManage($request), 403);
    }

    private function lockOrganization(): void
    {
        DB::table('organizations')->where('id', $this->organization())->lockForUpdate()->first();
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);
        $data = $request->validate(['group_id' => ['nullable', 'integer']]);
        $totals = $this->entries()->whereNull('voided_at')->selectRaw('group_id, kind, sum(amount) as total')
            ->groupBy('group_id', 'kind')->get()->groupBy('group_id');
        $groups = $this->groups()->orderByDesc('starts_on')->orderByDesc('id')->get()->map(function ($group) use ($totals): array {
            $values = ($totals->get($group->id) ?? collect())->pluck('total', 'kind');
            $paid = (float) ($values['contribution'] ?? 0);
            $received = (float) ($values['payout'] ?? 0);

            return [...(array) $group, 'paid' => round($paid, 2), 'received' => round($received, 2),
                'remaining' => round(max(0, (float) $group->installment * (int) $group->installments - $paid), 2),
                'payout_remaining' => round(max(0, (float) $group->expected_payout - $received), 2),
                'position' => round($paid - $received, 2)];
        });
        $entries = $this->entries()->whereNull('voided_at')
            ->when($data['group_id'] ?? null, fn ($q, $id) => $q->where('group_id', $id))
            ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(50);

        return response()->json(['data' => ['groups' => $groups, 'entries' => $entries, 'currency' => $this->currency(), 'can_manage' => $this->canManage($request)]]);
    }

    public function saveGroup(Request $request, ?int $group = null): JsonResponse
    {
        $this->authorizeAccess($request, true);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'payout_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:ends_on'],
            'installment' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999'],
            'installments' => ['required', 'integer', 'min:1', 'max:600'],
            'expected_payout' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $id = DB::transaction(function () use ($group, $data): int {
            $this->lockOrganization();
            if ($group !== null) {
                abort_unless($this->groups()->where('id', $group)->exists(), 404);
                if ($this->entries()->where('group_id', $group)->whereNull('voided_at')->whereDate('occurred_on', '<', $data['starts_on'])->exists()) {
                    throw ValidationException::withMessages(['starts_on' => ['Start date cannot be after an existing movement.']]);
                }
                $this->groups()->where('id', $group)->update([...$data, 'updated_at' => now()]);

                return $group;
            }

            return DB::table('finance_savings_groups')->insertGetId([...$data, 'organization_id' => $this->organization(), 'currency' => $this->currency(), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);

        return response()->json(['data' => ['id' => $id]]);
    }

    private function syncEntry(int $id): void
    {
        app(LedgerPostingService::class)->sync(FinanceSavingsEntry::query()->findOrFail($id));
    }

    public function saveEntry(Request $request, AccountingPeriodService $periods, ?int $entry = null): JsonResponse
    {
        $this->authorizeAccess($request, true);
        $data = $request->validate([
            'group_id' => ['required', 'integer'],
            'kind' => ['required', 'in:contribution,payout'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', 'in:cash,bank_transfer'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $id = DB::transaction(function () use ($request, $periods, $entry, $data): int {
            $this->lockOrganization();
            $group = $this->groups()->where('id', $data['group_id'])->first();
            abort_unless($group, 404);
            abort_if($group->currency !== $this->currency(), 422);
            if ($data['occurred_on'] < $group->starts_on) {
                throw ValidationException::withMessages(['occurred_on' => ['Movement cannot precede the group start.']]);
            }
            $periods->assertOpen($data['occurred_on']);
            $duplicate = $this->entries()->whereNull('voided_at')->where('group_id', $group->id)
                ->where('kind', $data['kind'])->where('amount', $data['amount'])->where('method', $data['method'])
                ->whereDate('occurred_on', $data['occurred_on'])->where('reference', $data['reference'] ?? null)
                ->when($entry !== null, fn ($q) => $q->where('id', '!=', $entry))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['amount' => ['Identical movement already exists. Use a distinct reference for genuinely separate payments.']]);
            }
            $actor = (int) $request->user()->id;
            if ($entry !== null) {
                $old = $this->entries()->where('id', $entry)->whereNull('voided_at')->first();
                abort_unless($old, 404);
                abort_unless($old->currency === $group->currency, 422);
                $periods->assertOpen($old->occurred_on);
                $this->entries()->where('id', $entry)->update(['voided_at' => now(), 'voided_by' => $actor, 'updated_at' => now()]);
                $this->syncEntry($entry);
            }
            unset($data['confirmed']);
            $id = DB::table('finance_savings_entries')->insertGetId([...$data, 'organization_id' => $this->organization(),
                'currency' => $group->currency, 'replaces_id' => $entry, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            $this->syncEntry($id);

            return $id;
        }, 3);

        return response()->json(['data' => ['id' => $id]]);
    }

    public function voidEntry(Request $request, AccountingPeriodService $periods, int $entry): JsonResponse
    {
        $this->authorizeAccess($request, true);
        DB::transaction(function () use ($request, $periods, $entry): void {
            $this->lockOrganization();
            $old = $this->entries()->where('id', $entry)->whereNull('voided_at')->first();
            abort_unless($old, 404);
            $periods->assertOpen($old->occurred_on);
            $this->entries()->where('id', $entry)->update(['voided_at' => now(), 'voided_by' => $request->user()->id, 'updated_at' => now()]);
            $this->syncEntry($entry);
        }, 3);

        return response()->json(['data' => ['voided' => true]]);
    }
}
