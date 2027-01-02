<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\PettyExpenseController;
use App\Http\Requests\Finance\Period\ManageAccountingPeriodRequest;
use App\Http\Requests\Reports\SaveFactoryReviewRequest;
use App\Http\Requests\Reports\SaveReportCostRequest;
use App\Models\CashMovement;
use App\Models\Party;
use App\Queries\Finance\FinancePartnerQuery;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Parties\PartyBalanceOverview;
use App\Services\Parties\PartyBalanceSummary;
use App\Services\Reports\CashBoxAuditService;
use App\Services\Reports\CashBoxReportService;
use App\Services\Reports\ElectricityExpenseReportService;
use App\Services\Reports\FactoryCloseInputs;
use App\Services\Reports\FactoryProfitReview;
use App\Services\Reports\IncomeStatementService;
use App\Services\Reports\LegacyReportCurrencyGuard;
use App\Services\Reports\PhysicalCashService;
use App\Services\Reports\ProfitReconciliation;
use App\Services\Reports\ReportCostCorrections;
use App\Services\Reports\SalesReportService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportOverviewController extends Controller
{
    use ResolvesReportRange;

    /**
     * The numbers at the top of the reports home: the period against the one before it, and where the business
     * stands today (what customers owe, what is owed to suppliers, the stock).
     */
    public function overview(
        Request $request,
        IncomeStatementService $statements,
        PartyBalanceSummary $balances,
    ): JsonResponse {
        $this->authorizeReports($request);
        $this->authorizeLegacyManagementSources($request);

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfMonth());

        $days = $from->diffInDays($to) + 1;
        $previousTo = $from->subDay();
        $previousFrom = $previousTo->subDays($days - 1);

        return DB::transaction(fn () => $this->overviewSnapshot($from, $to, $previousFrom, $previousTo, $statements, $balances));
    }

    private function overviewSnapshot(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $previousFrom, CarbonImmutable $previousTo, IncomeStatementService $statements, PartyBalanceSummary $balances): JsonResponse
    {
        $statement = $statements->forRange($from, $to);
        $current = $statement['totals'];
        $previous = $statements->forRange($previousFrom, $previousTo)['totals'];

        $organizationId = app(TenantContext::class)->id();

        $cash = fn (CarbonImmutable $start, CarbonImmutable $end): float => (float) DB::table('cash_movements')
            ->where('organization_id', $organizationId)
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where(fn ($q) => $q->where('method', '!=', 'check')->orWhereIn('check_status', ['pending', 'cleared']))
            ->where('movement_date', '>=', $start->toDateString())
            ->where('movement_date', '<', $end->addDay()->toDateString())
            ->selectRaw("coalesce(sum(case when direction = 'incoming' then amount else -amount end), 0) as net")
            ->value('net');

        $positions = $balances->forParties(Party::query()->get(['id']), true, true, true);
        $stock = DB::table('inventory_balances as b')
            ->join('products as p', 'p.id', '=', 'b.product_id')
            ->where('b.organization_id', $organizationId)
            ->where('b.on_hand', '>', 0)
            ->whereNull('p.deleted_at') // an archived product is not part of the stock
            ->whereIn('p.type', ['product', 'raw_material'])
            ->where('p.track_inventory', true)
            ->selectRaw('coalesce(sum(b.on_hand * coalesce(p.cost_price, 0)), 0) as value')
            ->value('value');

        return response()->json([
            'data' => [
                'currency' => strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS')),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'previous_from' => $previousFrom->toDateString(),
                'previous_to' => $previousTo->toDateString(),
                'profit_preview' => $statement['profit_preview'],
                'lines_without_cost' => $statement['notes']['lines_without_cost'],
                'profit_breakdown' => [
                    'net_sales' => round($current['revenue'] - $current['sales_discounts'], 2),
                    'cost_of_goods' => $current['cost_of_goods'],
                    'operating_expenses' => $current['expenses_total'],
                    'wages' => $current['wages'],
                ],
                'period' => [
                    'revenue' => ['value' => $current['revenue'], 'previous' => $previous['revenue']],
                    'gross_profit' => ['value' => $current['gross_profit'], 'previous' => $previous['gross_profit']],
                    'expenses' => [
                        'value' => round($current['expenses_total'] + $current['wages'], 2),
                        'previous' => round($previous['expenses_total'] + $previous['wages'], 2),
                    ],
                    'net_profit' => ['value' => $current['net_profit'], 'previous' => $previous['net_profit']],
                    'net_cash' => ['value' => round($cash($from, $to), 2), 'previous' => round($cash($previousFrom, $previousTo), 2)],
                ],
                'today' => [
                    'receivables' => round(collect($positions)->sum('owed_to_us'), 2),
                    'payables' => round(collect($positions)->sum('we_owe'), 2),
                    'stock_value' => round((float) $stock, 2),
                ],
            ],
        ]);
    }

    public function cashBox(Request $request, CashBoxReportService $cash): JsonResponse
    {
        $this->authorizeReports($request);
        abort_unless(FinanceAuthorization::allows($request->user(), 'finance.cash.view'), 403);
        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfMonth());
        $today = CarbonImmutable::today();
        abort_if($to->gt($today), 422, 'The cash report cannot include future dates.');

        $data = $cash->forRange($from, $to);
        $drafts = CashMovement::query()
            ->where('direction', 'outgoing')->where('status', 'draft')->where('is_misc_sale', false)
            ->whereNull('party_id')->whereNull('reversal_of_id')->whereIn('category', PettyExpenseController::CATEGORIES)
            ->where('currency', $data['currency'])
            ->whereDate('movement_date', '>=', $data['from'])->whereDate('movement_date', '<=', $data['to'])
            ->selectRaw('count(*) as draft_count, coalesce(sum(amount), 0) as draft_total')->first();
        $data['petty_drafts'] = ['count' => (int) $drafts->draft_count, 'total' => round((float) $drafts->draft_total, 2)];
        $physical = app(PhysicalCashService::class)->forRange((int) app(TenantContext::class)->id(), $data['currency'], $data['from'], $data['to'], $data['opening_date'], $data['methods']);

        return response()->json(['data' => [
            'physical' => $physical,
            'can_confirm_physical' => FinanceAuthorization::allows($request->user(), 'finance.cash.correct'),
            ...$data,
            'today' => $cash->forRange($today, $today)['closing'],
            'as_of' => $today->toDateString(),
        ]]);
    }

    public function confirmPhysicalCash(Request $request, int $movement): JsonResponse
    {
        $this->authorizeReports($request);
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $data = $request->validate([
            'destination' => ['required', 'in:cash,noncash,unclassified'],
            'settled_on' => ['required_unless:destination,unclassified', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $tenant = app(TenantContext::class);
        $currency = strtoupper((string) ($tenant->organization()->preferences['currency'] ?? 'ILS'));
        app(PhysicalCashService::class)->confirm((int) $tenant->id(), $currency, $movement, $data, (int) $request->user()->id);

        return response()->json(['data' => ['saved' => true]]);
    }

    public function confirmOtherCashBatch(Request $request, PhysicalCashService $physical): JsonResponse
    {
        $this->authorizeReports($request);
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'before_or_equal:to'],
            'to' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'fingerprint' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'notes' => ['required', 'string', 'max:1000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        abort_if(CarbonImmutable::parse($data['from'])->diffInMonths(CarbonImmutable::parse($data['to'])) > 240, 422);
        $tenant = app(TenantContext::class);
        $currency = strtoupper((string) ($tenant->organization()->preferences['currency'] ?? 'ILS'));
        $count = $physical->confirmOtherBatch((int) $tenant->id(), $currency, $data['from'], $data['to'], $data['fingerprint'], (int) $request->user()->id, $data['notes']);

        return response()->json(['data' => ['count' => $count]]);
    }

    public function confirmCashEndorsement(Request $request): JsonResponse
    {
        $this->authorizeReports($request);
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $data = $request->validate([
            'receipt_id' => ['required', 'integer', 'min:1'],
            'payment_id' => ['required', 'integer', 'min:1'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $tenant = app(TenantContext::class);
        $currency = strtoupper((string) ($tenant->organization()->preferences['currency'] ?? 'ILS'));
        app(PhysicalCashService::class)->confirmPair((int) $tenant->id(), $currency, (int) $data['receipt_id'], (int) $data['payment_id'], (int) $request->user()->id);

        return response()->json(['data' => ['saved' => true]]);
    }

    public function cashBoxAudit(Request $request, CashBoxAuditService $audit): JsonResponse
    {
        $this->authorizeReports($request);
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());
        abort_if($to->gt(CarbonImmutable::today()) || $from->gt($to) || $from->diffInMonths($to) > 240, 422);

        return response()->json(['data' => $audit->forRange($from, $to)]);
    }

    public function saveReportCost(SaveReportCostRequest $request, ReportCostCorrections $costs): JsonResponse
    {
        $costs->save($request->validated(), $request->user()->id);

        return response()->json(['data' => ['saved' => true]], 201);
    }

    public function saveFactoryReview(SaveFactoryReviewRequest $request, FactoryProfitReview $reviews): JsonResponse
    {
        return response()->json(['data' => $reviews->save($request->validated(), $request->user()->id)], 201);
    }

    public function incomeStatement(Request $request, IncomeStatementService $statements): JsonResponse
    {
        $this->authorizeReports($request);
        $this->authorizeLegacyManagementSources($request);

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        abort_if($from->diffInMonths($to) > 36, 422, 'The period is limited to 36 months.');

        return DB::transaction(fn () => $this->incomeSnapshot($request, $from, $to, $statements));
    }

    private function incomeSnapshot(Request $request, CarbonImmutable $from, CarbonImmutable $to, IncomeStatementService $statements): JsonResponse
    {
        $data = $statements->forRange($from, $to);
        $data['cost_corrections'] = app(ReportCostCorrections::class)->history($from, $to, $data['currency'])->values();
        $data['can_correct_costs'] = ManageAccountingPeriodRequest::canManage() && $to->lte(CarbonImmutable::today());
        $data['factory'] = app(FactoryCloseInputs::class)->forRange($from, $to);
        $data['factory']['review'] = app(FactoryProfitReview::class)->latest($from, $to, $data['currency']);
        $data['factory']['can_save'] = ManageAccountingPeriodRequest::canManage();
        if (WorkspaceFeaturePermissions::allows($request->user(), 'reports.ledger_activity.view')) {
            $data['reconciliation'] = app(ProfitReconciliation::class)->forRange($from, $to, $data['currency']);
        }
        $organizationId = app(TenantContext::class)->id();
        $invoices = DB::table('financial_documents')
            ->where('organization_id', $organizationId)
            ->where('kind', 'sale_invoice')
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->where('issue_date', '>=', $from->toDateString())
            ->where('issue_date', '<', $to->addDay()->toDateString());
        $data['sales_position'] = [
            'as_of' => CarbonImmutable::today()->toDateString(),
            'invoice_total' => round((float) (clone $invoices)->sum('total'), 2),
            'outstanding' => round((float) (clone $invoices)->where('balance_due', '>', 0)->sum('balance_due'), 2),
        ];
        $positions = app(PartyBalanceSummary::class)->forParties(Party::query()->get(['id']), true, true, true);
        $stock = DB::table('inventory_balances as b')
            ->join('products as p', 'p.id', '=', 'b.product_id')
            ->where('b.organization_id', $organizationId)
            ->where('b.on_hand', '>', 0)
            ->whereNull('p.deleted_at')
            ->whereIn('p.type', ['product', 'raw_material'])
            ->where('p.track_inventory', true)
            ->selectRaw('coalesce(sum(b.on_hand * coalesce(p.cost_price, 0)), 0) as value')
            ->value('value');
        $data['business_position'] = [
            'as_of' => CarbonImmutable::today()->toDateString(),
            'receivables' => round(collect($positions)->sum('owed_to_us'), 2),
            'payables' => round(collect($positions)->sum('we_owe'), 2),
            'stock_value' => round((float) $stock, 2),
        ];

        if (FinanceAuthorization::allows($request->user(), 'finance.cash.view') && $to->lte(CarbonImmutable::today())) {
            $partners = app(FinancePartnerQuery::class);
            $data['partners'] = [
                'period' => $partners->periodTotals($from->toDateString(), $to->toDateString(), null),
                'balances' => $partners->partnerBalances($to->toDateString())
                    ->map(fn ($partner) => array_intersect_key($partner, array_flip(['name', 'profit', 'paid', 'draws', 'remaining']))),
            ];
            $data['cash_position'] = app(CashBoxReportService::class)->forRange($from, $to);
            $data['electricity'] = app(ElectricityExpenseReportService::class)->forRange($from, $to, $data['cash_position']['opening_date']);
        }

        return response()->json(['data' => $data]);
    }

    /** Profit by product or by customer, best first. */
    public function profitability(Request $request, IncomeStatementService $statements): JsonResponse
    {
        $this->authorizeReports($request);
        $this->authorizeLegacyManagementSources($request);

        $dimension = $request->validate(['dimension' => ['nullable', 'in:product,customer,order']])['dimension'] ?? 'product';

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return DB::transaction(fn () => response()->json(['data' => [
            'dimension' => $dimension,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            ...$statements->profitBy($dimension, $from, $to),
        ]]));
    }

    public function sales(Request $request, SalesReportService $sales): JsonResponse
    {
        $this->authorizeReports($request);
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.sales.view');
        $currency = $request->validate(['currency' => ['nullable', 'regex:/^[A-Z]{3}$/']])['currency'] ?? null;

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$sales->forRange($from, $to, $currency)]]);
    }

    /**
     * Who owes us (customers) or whom we owe (suppliers), by how old the debt is. These are the same balances the
     * Parties page shows, so the two always agree.
     */
    public function aging(Request $request, PartyBalanceOverview $overview): JsonResponse
    {
        $this->authorizeReports($request);
        $this->authorizeLegacyManagementSources($request, false);

        $side = $request->validate(['side' => ['nullable', 'in:customer,supplier']])['side'] ?? 'customer';

        return DB::transaction(fn () => $this->agingSnapshot($side, $overview));
    }

    private function agingSnapshot(string $side, PartyBalanceOverview $overview): JsonResponse
    {
        $currency = app(LegacyReportCurrencyGuard::class)->assertCurrentCurrency(false);
        $customers = $side === 'customer';

        $rows = collect($overview->agedRows(true, true, true))
            ->filter(fn (array $row): bool => ($customers ? $row['owed_to_us'] : $row['we_owe']) > 0.005)
            ->map(fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'total' => round($customers ? $row['owed_to_us'] : $row['we_owe'], 2),
                'current' => round($row['current'], 2),
                'days_31_60' => round($row['days_31_60'], 2),
                'over_60' => round($row['over_60'], 2),
                'oldest_days' => $row['oldest_days'],
            ])
            ->sortByDesc('total')
            ->values();

        return response()->json(['data' => [
            'side' => $side,
            'currency' => $currency,
            'as_of' => CarbonImmutable::today()->toDateString(),
            'rows' => $rows,
            'totals' => [
                'total' => round($rows->sum('total'), 2),
                'current' => round($rows->sum('current'), 2),
                'days_31_60' => round($rows->sum('days_31_60'), 2),
                'over_60' => round($rows->sum('over_60'), 2),
            ],
        ]]);
    }
}
