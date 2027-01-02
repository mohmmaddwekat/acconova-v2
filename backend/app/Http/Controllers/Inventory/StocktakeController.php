<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\GovernmentObligation;
use App\Models\Party;
use App\Models\StaffMember;
use App\Models\Stocktake;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\LedgerReportService;
use App\Services\Inventory\StocktakeService;
use App\Services\Parties\PartyBalanceSummary;
use App\Services\Reports\CashBoxReportService;
use App\Services\Staff\StaffPayrollSummaryService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class StocktakeController extends Controller
{
    public function sheet(Request $request, StocktakeService $stocktakes): JsonResponse
    {
        $data = $request->validate(['warehouse_id' => ['nullable', 'integer', 'min:1']]);

        return response()->json(['data' => $stocktakes->sheet($data['warehouse_id'] ?? null)]);
    }

    public function save(Request $request, StocktakeService $stocktakes): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('organization_id', app(TenantContext::class)->id())],
            'count_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
            'counts' => ['present', 'array', 'max:5000'],
            'counts.*.product_id' => ['required', 'integer', 'min:1'],
            'counts.*.warehouse_id' => ['required', 'integer', 'min:1'],
            'counts.*.counted' => ['nullable', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
        ]);

        $stocktakes->saveDraft($data['warehouse_id'] ?? null, $data['count_date'], $data['note'] ?? null, $data['counts'], $request->user()->id);

        return response()->json(['data' => $stocktakes->sheet($data['warehouse_id'] ?? null)]);
    }

    public function approve(Request $request, int $stocktake, StocktakeService $stocktakes): JsonResponse
    {
        $approved = $stocktakes->approve(Stocktake::findOrFail($stocktake), $request->user()->id);

        return response()->json(['data' => $stocktakes->archived($approved)]);
    }

    /**
     * The whole-business count: cash, what customers owe, what is owed to suppliers, stock, and every ledger account
     * (staff, partners and the rest) as at today. It is read-only and uses the existing report services.
     */
    public function position(Request $request, LedgerReportService $ledger, PartyBalanceSummary $balances, CashBoxReportService $cash, StaffPayrollSummaryService $payroll): JsonResponse
    {
        abort_unless(WorkspaceFeaturePermissions::allows($request->user(), 'reports.view'), 403);

        $asOf = CarbonImmutable::parse($request->validate(['to' => ['nullable', 'date_format:Y-m-d']])['to'] ?? 'today')->startOfDay();
        $today = $asOf->isFuture() ? CarbonImmutable::today() : $asOf;
        $parties = Party::query()->get(['id', 'name', 'company_name']);
        $positions = $balances->forParties($parties, true, true, true, Carbon::instance($today)->endOfDay());
        $names = $parties->mapWithKeys(fn (Party $party): array => [$party->id => trim((string) $party->name) !== '' ? $party->name : (trim((string) $party->company_name) !== '' ? $party->company_name : '#'.$party->id)]);
        $top = function (string $key) use ($positions, $names): Collection {
            return collect($positions)
                ->filter(fn (array $position): bool => $position[$key] > 0.0001)
                ->map(fn (array $position, int $id): array => ['id' => $id, 'name' => (string) ($names[$id] ?? '#'.$id), 'amount' => round($position[$key], 2)])
                ->sortByDesc('amount')
                ->values();
        };
        $customers = $top('owed_to_us');
        $suppliers = $top('we_owe');
        $sheet = $ledger->balanceSheet($today);
        $staffRows = StaffMember::query()->where('active', true)->orderBy('name')->get()->map(function (StaffMember $member) use ($payroll): array {
            $summary = $payroll->summarize($member);

            return [
                'id' => $member->id,
                'name' => (string) $member->name,
                'job_title' => $member->job_title,
                'due' => round((float) $summary['remaining_due'], 2),
                'debt' => round((float) $summary['employee_debt_or_overpayment'], 2),
            ];
        })->filter(fn (array $row): bool => $row['due'] > 0 || $row['debt'] > 0)->sortByDesc(fn (array $row): float => max($row['due'], $row['debt']))->values();
        $obligations = GovernmentObligation::query()
            ->where('status', '!=', 'paid')
            ->where('balance_due', '>', 0)
            ->orderBy('due_date')
            ->get()
            ->map(fn (GovernmentObligation $obligation): array => [
                'id' => $obligation->id,
                'name' => (string) ($obligation->title ?: $obligation->authority_name),
                'authority' => $obligation->authority_name,
                'due_date' => $obligation->due_date?->toDateString(),
                'amount' => round((float) $obligation->balance_due, 2),
            ]);

        $cashPosition = FinanceAuthorization::allows($request->user(), 'finance.cash.view') ? $cash->forRange($today, $today) : null;

        return response()->json(['data' => [
            'as_of' => $today->toDateString(),
            'cash' => $cashPosition['closing'] ?? null,
            'cash_without_other' => $cashPosition['other_bridge']['closing_without_other'] ?? null,
            'stock_value' => $sheet['stock_check']['counted'] ?? (float) (collect($sheet['assets'])->firstWhere('code', '1200')['amount'] ?? 0),
            'stock_source' => $sheet['stock_check'] === null ? 'ledger' : 'inventory',
            'current_balances_date' => CarbonImmutable::today()->toDateString(),
            'customers' => ['total' => round($customers->sum('amount'), 2), 'count' => $customers->count(), 'top' => $customers->all()],
            'suppliers' => ['total' => round($suppliers->sum('amount'), 2), 'count' => $suppliers->count(), 'top' => $suppliers->all()],
            'staff' => ['due_total' => round($staffRows->sum('due'), 2), 'debt_total' => round($staffRows->sum('debt'), 2), 'count' => $staffRows->count(), 'rows' => $staffRows->all()],
            'obligations' => ['total' => round($obligations->sum('amount'), 2), 'count' => $obligations->count(), 'rows' => $obligations->all()],
            'assets' => $sheet['assets'],
            'assets_total' => $sheet['assets_total'],
            'liabilities' => $sheet['liabilities'],
            'liabilities_total' => $sheet['liabilities_total'],
            'equity' => $sheet['equity'],
            'equity_total' => $sheet['equity_total'],
        ]]);
    }

    public function archive(StocktakeService $stocktakes): JsonResponse
    {
        return response()->json(['data' => $stocktakes->archive()]);
    }

    public function show(int $stocktake, StocktakeService $stocktakes): JsonResponse
    {
        return response()->json(['data' => $stocktakes->archived(Stocktake::findOrFail($stocktake))]);
    }
}
