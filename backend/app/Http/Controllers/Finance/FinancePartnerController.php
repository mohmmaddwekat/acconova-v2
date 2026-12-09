<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinancePartnerEntry;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\LedgerPostingService;
use App\Services\Finance\PartnerCashEntries;
use App\Services\Reports\IncomeStatementService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FinancePartnerController extends Controller
{
    private function organization(): int
    {
        return (int) app(TenantContext::class)->id();
    }

    private function currency(): string
    {
        return strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }

    private function partners()
    {
        return DB::table('finance_partners')->where('organization_id', $this->organization());
    }

    private function entries()
    {
        return DB::table('finance_partner_entries')->where('organization_id', $this->organization());
    }

    private function distributions()
    {
        return DB::table('finance_partner_distributions')->where('organization_id', $this->organization());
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
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            'partner_id' => ['nullable', 'integer'],
        ]);
        $currency = $this->currency();
        $totals = $this->entries()->whereNull('voided_at')->where('currency', $currency)
            ->whereDate('occurred_on', '<=', $data['to'])
            ->selectRaw('partner_id, kind, sum(amount) as total')->groupBy('partner_id', 'kind')->get()->groupBy('partner_id');
        $partners = $this->partners()->orderBy('id')->get()->map(function ($partner) use ($totals): array {
            $values = ($totals->get($partner->id) ?? collect())->pluck('total', 'kind');
            $capital = (float) ($values['capital_deposit'] ?? 0) - (float) ($values['capital_return'] ?? 0);
            $profit = (float) ($values['profit_allocation'] ?? 0);
            $paid = (float) ($values['profit_payment'] ?? 0);
            $draws = (float) ($values['draw'] ?? 0) - (float) ($values['draw_return'] ?? 0);

            return [...(array) $partner, 'capital' => round($capital, 2), 'profit' => round($profit, 2),
                'paid' => round($paid, 2), 'draws' => round($draws, 2), 'remaining' => round($profit - $paid - $draws, 2)];
        });
        $entries = $this->entries()->where('currency', $currency)->whereNull('voided_at')
            ->whereDate('occurred_on', '>=', $data['from'])
            ->whereDate('occurred_on', '<=', $data['to'])
            ->when($data['partner_id'] ?? null, fn ($query, $id) => $query->where('partner_id', $id))
            ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(50);
        $periodTotals = $this->entries()->where('currency', $currency)->whereNull('voided_at')
            ->whereDate('occurred_on', '>=', $data['from'])
            ->whereDate('occurred_on', '<=', $data['to'])
            ->when($data['partner_id'] ?? null, fn ($query, $id) => $query->where('partner_id', $id))
            ->selectRaw('kind, sum(amount) as total')->groupBy('kind')->pluck('total', 'kind');
        $priorCount = $this->entries()->where('currency', $currency)->whereNull('voided_at')
            ->whereDate('occurred_on', '<', $data['from'])
            ->when($data['partner_id'] ?? null, fn ($query, $id) => $query->where('partner_id', $id))->count();
        $distributions = $this->distributions()->where('currency', $currency)->whereNull('voided_at')
            ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(20, ['*'], 'distribution_page');

        return response()->json(['data' => [
            'currency' => $currency, 'partners' => $partners, 'entries' => $entries,
            'from' => $data['from'], 'to' => $data['to'],
            'prior_count' => $priorCount,
            'period_totals' => [
                'capital' => round((float) ($periodTotals['capital_deposit'] ?? 0) - (float) ($periodTotals['capital_return'] ?? 0), 2),
                'profit' => round((float) ($periodTotals['profit_allocation'] ?? 0), 2),
                'paid' => round((float) ($periodTotals['profit_payment'] ?? 0), 2),
                'draws' => round((float) ($periodTotals['draw'] ?? 0) - (float) ($periodTotals['draw_return'] ?? 0), 2),
            ],
            'distributions' => $distributions, 'can_manage' => $this->canManage($request),
            'can_view_profit' => FinanceAuthorization::allows($request->user(), 'finance.sales.view')
                && FinanceAuthorization::allows($request->user(), 'finance.purchases.view'),
        ]]);
    }

    public function savePartner(Request $request, ?int $partner = null): JsonResponse
    {
        $this->authorizeAccess($request, true);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'ownership_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'profit_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
        ]);
        $id = DB::transaction(function () use ($partner, $data): int {
            $this->lockOrganization();
            if ($partner !== null) {
                abort_unless($this->partners()->where('id', $partner)->exists(), 404);
            }

            $others = $this->partners()->when($partner !== null, fn ($q) => $q->where('id', '!=', $partner));
            foreach (['ownership_percent', 'profit_percent'] as $field) {
                if (round((float) (clone $others)->sum($field) + (float) $data[$field], 4) > 100) {
                    throw ValidationException::withMessages([$field => ['Total partner percentages cannot exceed 100%.']]);
                }
            }

            if ($partner !== null) {
                $this->partners()->where('id', $partner)->update([...$data, 'updated_at' => now()]);

                return $partner;
            }

            return DB::table('finance_partners')->insertGetId([...$data, 'organization_id' => $this->organization(), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);

        return response()->json(['data' => ['id' => $id]]);
    }

    private function syncEntry(int $id): void
    {
        app(LedgerPostingService::class)->sync(FinancePartnerEntry::query()->findOrFail($id));
    }

    public function saveEntry(Request $request, AccountingPeriodService $periods, ?int $entry = null): JsonResponse
    {
        $this->authorizeAccess($request, true);
        $data = $request->validate([
            'partner_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in([...PartnerCashEntries::INCOMING, ...PartnerCashEntries::OUTGOING])],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', 'in:cash,bank_transfer'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $id = DB::transaction(function () use ($request, $periods, $entry, $data): int {
            $this->lockOrganization();
            abort_unless($this->partners()->where('id', $data['partner_id'])->exists(), 404);
            $periods->assertOpen($data['occurred_on']);
            $actor = (int) $request->user()->id;
            if ($entry !== null) {
                $old = $this->entries()->where('id', $entry)->whereNull('voided_at')->whereNull('distribution_id')->first();
                abort_unless($old, 404);
                $periods->assertOpen($old->occurred_on);
                abort_unless($old->currency === $this->currency(), 422);
                $this->entries()->where('id', $entry)->update(['voided_at' => now(), 'voided_by' => $actor, 'updated_at' => now()]);
                $this->syncEntry($entry);
            }
            unset($data['confirmed']);

            $id = DB::table('finance_partner_entries')->insertGetId([
                ...$data, 'organization_id' => $this->organization(), 'currency' => $this->currency(),
                'replaces_id' => $entry, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
            ]);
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
            $old = $this->entries()->where('id', $entry)->whereNull('voided_at')->whereNull('distribution_id')->first();
            abort_unless($old, 404);
            $periods->assertOpen($old->occurred_on);
            $this->entries()->where('id', $entry)->update(['voided_at' => now(), 'voided_by' => $request->user()->id, 'updated_at' => now()]);
            $this->syncEntry($entry);
        }, 3);

        return response()->json(['data' => ['voided' => true]]);
    }

    public function profit(Request $request, IncomeStatementService $income): JsonResponse
    {
        $this->authorizeAccess($request);
        FinanceAuthorization::authorize($request->user(), 'finance.sales.view');
        FinanceAuthorization::authorize($request->user(), 'finance.purchases.view');
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
        ]);
        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        abort_if($from->diffInDays($to) > 3660, 422);
        $report = $income->forRange($from, $to);

        return response()->json(['data' => ['net_profit' => $report['totals']['net_profit'], 'missing_costs' => $report['notes']['lines_without_cost']]]);
    }

    public function distribute(Request $request, AccountingPeriodService $periods): JsonResponse
    {
        $this->authorizeAccess($request, true);
        $data = $request->validate([
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from', 'before_or_equal:today'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_to', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $id = DB::transaction(function () use ($request, $periods, $data): int {
            $this->lockOrganization();
            $periods->assertOpen($data['occurred_on']);
            $partners = $this->partners()->where('profit_percent', '>', 0)->orderBy('id')->get();
            if (round((float) $partners->sum('profit_percent'), 4) !== 100.0) {
                throw ValidationException::withMessages(['amount' => ['Total profit shares must equal 100%.']]);
            }
            if ($this->distributions()->whereNull('voided_at')->where('currency', $this->currency())
                ->where('period_from', '<=', $data['period_to'])->where('period_to', '>=', $data['period_from'])->exists()) {
                throw ValidationException::withMessages(['period_from' => ['An approved distribution already overlaps this profit period.']]);
            }
            unset($data['confirmed']);
            $actor = (int) $request->user()->id;
            $id = DB::table('finance_partner_distributions')->insertGetId([
                ...$data, 'organization_id' => $this->organization(), 'currency' => $this->currency(),
                'created_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $cents = (int) round((float) $data['amount'] * 100);
            $allocated = 0;
            $weight = 0.0;
            foreach ($partners as $partner) {
                $weight += (float) $partner->profit_percent;
                $target = (int) round($cents * min($weight, 100) / 100);
                $share = $target - $allocated;
                $allocated = $target;
                if ($share <= 0) {
                    continue;
                }
                $entryId = DB::table('finance_partner_entries')->insertGetId([
                    'organization_id' => $this->organization(), 'partner_id' => $partner->id, 'distribution_id' => $id,
                    'kind' => 'profit_allocation', 'amount' => $share / 100, 'occurred_on' => $data['occurred_on'],
                    'currency' => $this->currency(), 'notes' => $data['notes'] ?? null,
                    'created_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->syncEntry($entryId);
            }

            return $id;
        }, 3);

        return response()->json(['data' => ['id' => $id]]);
    }

    public function voidDistribution(Request $request, AccountingPeriodService $periods, int $distribution): JsonResponse
    {
        $this->authorizeAccess($request, true);
        DB::transaction(function () use ($request, $periods, $distribution): void {
            $this->lockOrganization();
            $old = $this->distributions()->where('id', $distribution)->whereNull('voided_at')->first();
            abort_unless($old, 404);
            $periods->assertOpen($old->occurred_on);
            $void = ['voided_at' => now(), 'voided_by' => $request->user()->id, 'updated_at' => now()];
            $this->distributions()->where('id', $distribution)->update($void);
            $entries = $this->entries()->where('distribution_id', $distribution)->whereNull('voided_at')->pluck('id');
            $this->entries()->where('distribution_id', $distribution)->update($void);
            foreach ($entries as $id) {
                $this->syncEntry((int) $id);
            }
        }, 3);

        return response()->json(['data' => ['voided' => true]]);
    }
}
