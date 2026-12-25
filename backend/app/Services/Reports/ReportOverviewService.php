<?php

namespace App\Services\Reports;

use App\Models\Party;
use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Parties\PartyBalanceOverview;
use App\Services\Parties\PartyBalanceSummary;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The numbers behind the reports home: period overview, cash box, income statement, profitability and debt aging.
 */
class ReportOverviewService
{
    public function __construct(
        private TenantContext $tenant,
        private IncomeStatementService $statements,
        private PartyBalanceSummary $balances,
        private CashBoxReportService $cashBox,
    ) {}

    /**
     * The period against the one before it, and where the business stands today (receivables, payables, stock).
     *
     * @return array<string, mixed>
     */
    public function overview(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = $from->diffInDays($to) + 1;
        $previousTo = $from->subDay();
        $previousFrom = $previousTo->subDays($days - 1);

        return DB::transaction(fn () => $this->overviewSnapshot($from, $to, $previousFrom, $previousTo));
    }

    /**
     * Cash-box totals with the physical-cash view; the range may not include future dates.
     *
     * @return array<string, mixed>
     */
    public function cashBox(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $today = CarbonImmutable::today();
        abort_if($to->gt($today), 422, 'The cash report cannot include future dates.');

        $data = $this->cashBox->forRange($from, $to);
        $physical = app(PhysicalCashService::class)->forRange((int) $this->tenant->id(), $data['currency'], $data['from'], $data['to'], $data['opening_date'], $data['methods']);

        return [
            'physical' => $physical,
            'can_confirm_physical' => FinanceAuthorization::allows($user, 'finance.cash.correct'),
            ...$data,
            'today' => $this->cashBox->forRange($today, $today)['closing'],
            'as_of' => $today->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  destination, settled_on, notes
     */
    public function confirmPhysicalCash(User $user, int $movement, array $data): void
    {
        app(PhysicalCashService::class)->confirm((int) $this->tenant->id(), $this->currency(), $movement, $data, (int) $user->id);
    }

    public function confirmCashEndorsement(User $user, int $receiptId, int $paymentId): void
    {
        app(PhysicalCashService::class)->confirmPair((int) $this->tenant->id(), $this->currency(), $receiptId, $paymentId, (int) $user->id);
    }

    /**
     * @return array<string, mixed>
     */
    public function cashBoxAudit(CarbonImmutable $from, CarbonImmutable $to): array
    {
        abort_if($to->gt(CarbonImmutable::today()) || $from->gt($to) || $from->diffInMonths($to) > 240, 422);

        return app(CashBoxAuditService::class)->forRange($from, $to);
    }

    /**
     * The income statement with the sales, receivables, stock and (when allowed) cash positions next to it.
     *
     * @return array<string, mixed>
     */
    public function incomeStatement(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        abort_if($from->diffInMonths($to) > 36, 422, 'The period is limited to 36 months.');

        return DB::transaction(fn () => $this->incomeSnapshot($user, $from, $to));
    }

    /**
     * Profit by product or by customer, best first.
     *
     * @return array<string, mixed>
     */
    public function profitability(string $dimension, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::transaction(fn () => [
            'dimension' => $dimension,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            ...$this->statements->profitBy($dimension, $from, $to),
        ]);
    }

    /**
     * Who owes us (customers) or whom we owe (suppliers), by how old the debt is. These are the same balances the
     * Parties page shows, so the two always agree.
     *
     * @return array<string, mixed>
     */
    public function aging(string $side): array
    {
        return DB::transaction(fn () => $this->agingSnapshot($side));
    }

    private function currency(): string
    {
        return strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
    }

    private function stockValue(): float
    {
        return round((float) DB::table('inventory_balances as b')
            ->join('products as p', 'p.id', '=', 'b.product_id')
            ->where('b.organization_id', $this->tenant->id())
            ->where('b.on_hand', '>', 0)
            ->whereNull('p.deleted_at') // an archived product is not part of the stock
            ->whereIn('p.type', ['product', 'raw_material'])
            ->where('p.track_inventory', true)
            ->selectRaw('coalesce(sum(b.on_hand * coalesce(p.cost_price, 0)), 0) as value')
            ->value('value'), 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function overviewSnapshot(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $previousFrom, CarbonImmutable $previousTo): array
    {
        $current = $this->statements->forRange($from, $to)['totals'];
        $previous = $this->statements->forRange($previousFrom, $previousTo)['totals'];
        $organizationId = $this->tenant->id();

        $cash = fn (CarbonImmutable $start, CarbonImmutable $end): float => (float) DB::table('cash_movements')
            ->where('organization_id', $organizationId)
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where(fn ($q) => $q->where('method', '!=', 'check')->orWhereIn('check_status', ['pending', 'cleared']))
            ->where('movement_date', '>=', $start->toDateString())
            ->where('movement_date', '<', $end->addDay()->toDateString())
            ->selectRaw("coalesce(sum(case when direction = 'incoming' then amount else -amount end), 0) as net")
            ->value('net');

        $positions = $this->balances->forParties(Party::query()->get(['id']), true, true, true);

        return [
            'currency' => $this->currency(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'previous_from' => $previousFrom->toDateString(),
            'previous_to' => $previousTo->toDateString(),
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
                'stock_value' => $this->stockValue(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function incomeSnapshot(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $data = $this->statements->forRange($from, $to);
        $invoices = DB::table('financial_documents')
            ->where('organization_id', $this->tenant->id())
            ->where('kind', 'sale_invoice')
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->where('issue_date', '>=', $from->toDateString())
            ->where('issue_date', '<', $to->addDay()->toDateString());
        $data['sales_position'] = [
            'as_of' => CarbonImmutable::today()->toDateString(),
            'invoice_total' => round((float) (clone $invoices)->sum('total'), 2),
            'outstanding' => round((float) (clone $invoices)->where('balance_due', '>', 0)->sum('balance_due'), 2),
        ];
        $positions = $this->balances->forParties(Party::query()->get(['id']), true, true, true);
        $data['business_position'] = [
            'as_of' => CarbonImmutable::today()->toDateString(),
            'receivables' => round(collect($positions)->sum('owed_to_us'), 2),
            'payables' => round(collect($positions)->sum('we_owe'), 2),
            'stock_value' => $this->stockValue(),
        ];

        if (FinanceAuthorization::allows($user, 'finance.cash.view') && $to->lte(CarbonImmutable::today())) {
            $data['cash_position'] = $this->cashBox->forRange($from, $to);
            $data['electricity'] = app(ElectricityExpenseReportService::class)->forRange($from, $to, $data['cash_position']['opening_date']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function agingSnapshot(string $side): array
    {
        $currency = app(LegacyReportCurrencyGuard::class)->assertCurrentCurrency(false);
        $customers = $side === 'customer';

        $rows = collect(app(PartyBalanceOverview::class)->agedRows(true, true, true))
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

        return [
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
        ];
    }
}
