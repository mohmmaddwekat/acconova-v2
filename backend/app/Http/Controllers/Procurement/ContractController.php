<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ContractController extends Controller
{
    public function page(Request $request): Response
    {
        $this->authorizeContract($request, 'view');

        return Inertia::render('Procurement/Contracts');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeContract($request, 'view');
        $organization = $this->org();
        $contracts = $this->contracts()->leftJoin('parties as supplier', function ($join): void {
            $join->on('supplier.id', '=', 'procurement_contracts.supplier_id')
                ->on('supplier.organization_id', '=', 'procurement_contracts.organization_id');
        })->leftJoin('procurement_tenders as tender', function ($join): void {
            $join->on('tender.id', '=', 'procurement_contracts.tender_id')
                ->on('tender.organization_id', '=', 'procurement_contracts.organization_id');
        })->select('procurement_contracts.*', 'supplier.name as supplier_name', 'supplier.company_name', 'tender.number as tender_number')
            ->orderByDesc('procurement_contracts.id')->limit(501)->get();
        $items = $this->obligations()->whereIn('contract_id', $contracts->take(500)->pluck('id'))
            ->orderBy('due_on')->orderBy('id')->get()->groupBy('contract_id');
        $rows = $contracts->take(500)->map(function (object $row) use ($items): object {
            $row->supplier_name = $row->company_name ?: $row->supplier_name;
            unset($row->company_name);
            $row->obligations = $items->get($row->id, collect())->values();
            $row->expiring = $row->status === 'active'
                && $row->ends_on <= CarbonImmutable::today()->addDays((int) $row->notice_days)->toDateString();
            $row->late_obligations = $row->status === 'active'
                ? $row->obligations->filter(fn ($item): bool => $item->status === 'pending' && $item->due_on < today()->toDateString())->count() : 0;

            return $row;
        })->values();

        $canManage = WorkspaceFeaturePermissions::allows($request->user(), 'finance.contracts.manage');
        $eligible = $canManage && WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.view')
            ? DB::table('procurement_tenders as t')
                ->join('procurement_tender_invitations as i', function ($join): void {
                    $join->on('i.id', '=', 't.winning_invitation_id')->on('i.tender_id', '=', 't.id')->on('i.organization_id', '=', 't.organization_id');
                })->where('t.organization_id', $organization)->whereIn('t.status', ['awarded', 'converted'])
                ->whereNotNull('i.total')->whereNotExists(function ($query): void {
                    $query->selectRaw('1')->from('procurement_contracts as c')->whereColumn('c.tender_id', 't.id')->whereColumn('c.organization_id', 't.organization_id');
                })->select('t.id', 't.number', 't.title', 't.currency', 'i.total', 'i.supplier_id')->orderByDesc('t.id')->limit(250)->get()
            : [];
        $suppliers = $canManage ? Party::query()->usableForNewBusiness()->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))
            ->orderBy('name')->limit(1000)->get(['id', 'name', 'company_name']) : [];

        return response()->json([
            'data' => $rows, 'truncated' => $contracts->count() > 500,
            'eligible_tenders' => $eligible, 'suppliers' => $suppliers, 'currency' => $this->currency(),
            'can_manage' => $canManage,
            'can_activate' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.contracts.activate'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $this->validateDraft($request, true);
        $id = DB::transaction(function () use ($request, $input): int {
            $tenderId = $input['tender_id'] ?? null;
            $currency = $this->currency();
            if ($tenderId) {
                WorkspaceFeaturePermissions::authorize($request->user(), 'finance.tenders.view');
                $tender = DB::table('procurement_tenders')->where('organization_id', $this->org())->where('id', $tenderId)
                    ->whereIn('status', ['awarded', 'converted'])->lockForUpdate()->first();
                abort_unless($tender, 404);
                if ($this->contracts()->where('tender_id', $tender->id)->exists()) {
                    throw ValidationException::withMessages(['tender_id' => 'A contract already exists for this tender.']);
                }
                $offer = DB::table('procurement_tender_invitations')->where('organization_id', $this->org())
                    ->where('tender_id', $tender->id)->where('id', $tender->winning_invitation_id)->whereNotNull('submitted_at')->first();
                abort_unless($offer && $offer->total !== null, 422);
                $supplier = $offer->supplier_id;
                $value = $offer->total;
                $currency = $tender->currency;
            } else {
                $supplier = $input['supplier_id'];
                $value = $input['value'];
                abort_unless(Party::query()->usableForNewBusiness()->whereKey($supplier)->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))->exists(), 422);
            }

            $id = DB::table('procurement_contracts')->insertGetId([
                'organization_id' => $this->org(), 'number' => 'TEMP-'.Str::uuid(),
                'tender_id' => $tenderId, 'supplier_id' => $supplier, 'currency' => $currency, 'value' => $value,
                'title' => $input['title'], 'reference' => $input['reference'] ?? null,
                'starts_on' => $input['starts_on'], 'ends_on' => $input['ends_on'], 'notice_days' => $input['notice_days'],
                'notes' => $input['notes'] ?? null, 'created_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->contracts()->where('id', $id)->update(['number' => 'CTR-'.now()->format('Y').'-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT)]);

            return (int) $id;
        });

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function update(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $this->validateDraft($request, false);
        DB::transaction(function () use ($contract, $input): void {
            $row = $this->find($contract);
            abort_unless($row->status === 'draft', 422);
            $changes = [
                'title' => $input['title'], 'reference' => $input['reference'] ?? null,
                'starts_on' => $input['starts_on'], 'ends_on' => $input['ends_on'],
                'notice_days' => $input['notice_days'], 'notes' => $input['notes'] ?? null, 'updated_at' => now(),
            ];
            if (! $row->tender_id && isset($input['value'])) {
                $changes['value'] = $input['value'];
            }
            $this->contracts()->where('id', $contract)->update($changes);
        });

        return response()->json(['data' => ['id' => $contract]]);
    }

    public function transition(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'activate');
        $input = $request->validate(['status' => ['required', 'in:active,completed,cancelled'], 'reason' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $contract, $input): void {
            $row = $this->find($contract);
            $allowed = match ($row->status) {
                'draft' => ['active', 'cancelled'],
                'active' => ['completed', 'cancelled'],
                default => [],
            };
            abort_unless(in_array($input['status'], $allowed, true), 422);
            if ($input['status'] === 'completed') {
                abort_if($this->obligations()->where('contract_id', $contract)->where('status', 'pending')->exists(), 422, 'Resolve pending obligations before completion.');
            }
            $this->contracts()->where('id', $contract)->update([
                'status' => $input['status'], 'status_reason' => $input['reason'], 'status_changed_by' => $request->user()->id,
                'status_changed_at' => now(), 'updated_at' => now(),
            ]);
        });

        return response()->json(['data' => ['id' => $contract]]);
    }

    public function addObligation(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $request->validate(['title' => ['required', 'string', 'max:180'], 'due_on' => ['required', 'date_format:Y-m-d']]);
        $id = DB::transaction(function () use ($contract, $input): int {
            $row = $this->find($contract);
            abort_unless(in_array($row->status, ['draft', 'active'], true), 422);

            return DB::table('procurement_contract_obligations')->insertGetId([
                'organization_id' => $this->org(), 'contract_id' => $contract,
                'title' => $input['title'], 'due_on' => $input['due_on'], 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function resolveObligation(Request $request, int $contract, int $obligation): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $request->validate(['status' => ['required', 'in:completed,waived'], 'resolution' => ['required', 'string', 'max:2000']]);
        if ($input['status'] === 'waived') {
            $this->authorizeContract($request, 'activate');
        }
        DB::transaction(function () use ($request, $contract, $obligation, $input): void {
            $row = $this->find($contract);
            abort_unless(in_array($row->status, ['draft', 'active'], true), 422);
            $record = $this->obligations()->where('contract_id', $contract)->where('id', $obligation)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_unless($record->status === 'pending', 422);
            $this->obligations()->where('id', $obligation)->where('contract_id', $contract)->update([
                'status' => $input['status'], 'resolution' => $input['resolution'], 'resolved_by' => $request->user()->id,
                'resolved_at' => now(), 'updated_at' => now(),
            ]);
        });

        return response()->json(['data' => ['id' => $obligation]]);
    }

    private function validateDraft(Request $request, bool $creating): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:180'], 'reference' => ['nullable', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notice_days' => ['required', 'integer', 'min:0', 'max:365'], 'notes' => ['nullable', 'string', 'max:10000'],
            'value' => [$creating ? 'required_without:tender_id' : 'nullable', 'nullable', 'numeric', 'min:0', 'max:99999999999999.9999'],
        ];
        if ($creating) {
            $rules['tender_id'] = ['nullable', 'integer'];
            $rules['supplier_id'] = ['required_without:tender_id', 'nullable', 'integer'];
        }

        return $request->validate($rules);
    }

    private function find(int $id): object
    {
        $row = $this->contracts()->where('id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    private function contracts(): Builder
    {
        return DB::table('procurement_contracts')->where('procurement_contracts.organization_id', $this->org());
    }

    private function obligations(): Builder
    {
        return DB::table('procurement_contract_obligations')->where('organization_id', $this->org());
    }

    private function authorizeContract(Request $request, string $action): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.view');
        if ($action !== 'view') {
            WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.'.$action);
        }
    }

    private function org(): int
    {
        return app(TenantContext::class)->id();
    }

    private function currency(): string
    {
        return strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }
}
