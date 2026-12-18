<?php

namespace App\Services\AI;

use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Reports\ActualCashFlowService;
use App\Services\Reports\CashBoxReportService;
use App\Services\Reports\ContractReportService;
use App\Services\Reports\IncomeStatementService;
use App\Services\Reports\OrderFlowReportService;
use App\Services\Reports\ProductionReportService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BusinessAdvisorSnapshot
{
    public const FOCUSES = ['all', 'sales', 'cash', 'inventory', 'production', 'procurement', 'staff'];

    public function __construct(
        private readonly AiBusinessToolRegistry $tools,
        private readonly CashBoxReportService $cash,
        private readonly ContractReportService $contracts,
        private readonly ActualCashFlowService $actualCashFlow,
        private readonly OrderFlowReportService $orderFlow,
        private readonly ProductionReportService $production,
        private readonly TenantContext $tenant,
    ) {}

    public function build(User $user, CarbonImmutable $from, CarbonImmutable $to, string $focus): array
    {
        $days = (int) $from->diffInDays($to) + 1;
        $previousFrom = $from->subDays($days);
        $previousTo = $from->subDay();
        $blocks = [];
        $selected = fn (string ...$keys): bool => $focus === 'all' || in_array($focus, $keys, true);
        $reports = WorkspaceFeaturePermissions::allows($user, 'reports.view');

        foreach ([
            ['sales', 'sale_invoice', 'finance.sales.view', '/app/invoices', '/app/reports/ar-aging', 'sales'],
            ['purchases', 'purchase_invoice', 'finance.purchases.view', '/app/invoices/purchases', '/app/reports/ap-aging', 'procurement'],
        ] as [$key, $kind, $permission, $source, $agingSource, $section]) {
            if (! $selected($section, 'cash') || ! FinanceAuthorization::allows($user, $permission)) {
                continue;
            }

            $current = $this->invoices($kind, $from, $to);
            $previous = $this->invoices($kind, $previousFrom, $previousTo);
            $metrics = [];
            foreach ($current->keys()->merge($previous->keys())->unique()->sort() as $currency) {
                $metrics[] = $this->metric('invoice_count', $current->get($currency)?->invoice_count ?? 0, $previous->get($currency)?->invoice_count ?? 0, $currency.' invoices');
                $metrics[] = $this->metric('invoiced_total', $current->get($currency)?->invoiced_total ?? 0, $previous->get($currency)?->invoiced_total ?? 0, $currency);
            }
            $blocks[] = $this->block($key, $source, 'period', $metrics, 'Issued invoice totals, not net revenue, profit or cash receipts.');
            $overdue = FinancialDocument::query()
                ->where('organization_id', $this->tenant->id())
                ->where('kind', $kind)
                ->whereIn('status', ['issued', 'partially_paid', 'overpaid'])
                ->whereDate('due_date', '<', today())
                ->where('balance_due', '>', 0)
                ->groupBy('currency')
                ->selectRaw('currency, count(*) as invoice_count, sum(balance_due) as outstanding')
                ->orderBy('currency')->get();
            $metrics = [];
            foreach ($overdue as $row) {
                $metrics[] = $this->metric('overdue_count', $row->invoice_count, null, $row->currency.' invoices');
                $metrics[] = $this->metric('overdue_balance', $row->outstanding, null, $row->currency);
            }
            $blocks[] = $this->block($key.'_overdue', $reports ? $agingSource : $source, 'current', $metrics, 'Current overdue issued invoices with a positive unpaid balance, not the full party balance.');
        }

        if ($selected('sales') && WorkspaceFeaturePermissions::allows($user, 'operations.pipeline.view')) {
            $base = DB::table('sales_opportunities')->where('organization_id', $this->tenant->id());
            $open = (clone $base)->whereNotIn('stage', ['won', 'lost']);
            $inbound = (clone $base)->whereIn('request_kind', ['rfi', 'rfq', 'rfp']);
            $count = static fn ($query, string $column, CarbonImmutable $start, CarbonImmutable $end): int => (clone $query)
                ->where($column, '>=', $start->toDateString())->where($column, '<', $end->addDay()->toDateString())->count();
            $blocks[] = $this->block('sales_pipeline_activity', '/app/crm/pipeline', 'period', [
                $this->metric('pipeline_created', $count($base, 'created_at', $from, $to), $count($base, 'created_at', $previousFrom, $previousTo), 'opportunities'),
                $this->metric('inbound_requests_received', $count($inbound, 'received_on', $from, $to), $count($inbound, 'received_on', $previousFrom, $previousTo), 'requests'),
                $this->metric('inbound_responses_submitted', $count($inbound, 'submitted_on', $from, $to), $count($inbound, 'submitted_on', $previousFrom, $previousTo), 'requests'),
                $this->metric('pipeline_won_recorded', $count((clone $base)->where('stage', 'won'), 'outcome_on', $from, $to), $count((clone $base)->where('stage', 'won'), 'outcome_on', $previousFrom, $previousTo), 'opportunities'),
                $this->metric('pipeline_lost_recorded', $count((clone $base)->where('stage', 'lost'), 'outcome_on', $from, $to), $count((clone $base)->where('stage', 'lost'), 'outcome_on', $previousFrom, $previousTo), 'opportunities'),
            ], 'Recorded receipt and response dates and currently retained outcome dates. Legacy opportunities may lack outcome dates, and reopening clears a recorded outcome. Not a cohort conversion rate or an immutable history.');
            $metrics = [
                $this->metric('pipeline_open', (clone $open)->count(), null, 'opportunities'),
                $this->metric('pipeline_overdue_followup', (clone $open)->whereNotNull('next_action_on')->where('next_action_on', '<', today()->toDateString())->count(), null, 'opportunities'),
                $this->metric('inbound_overdue_response', (clone $open)->whereIn('request_kind', ['rfi', 'rfq', 'rfp'])->whereNull('submitted_on')->where('response_due_on', '<', today()->toDateString())->count(), null, 'requests'),
                $this->metric('inbound_submitted_late', (clone $inbound)->whereNotNull('submitted_on')->whereColumn('submitted_on', '>', 'response_due_on')->count(), null, 'requests'),
            ];
            $unknown = 0;
            foreach ((clone $open)->groupBy('currency')->selectRaw('currency, count(*) as records, sum(expected_value) as value')->get() as $row) {
                if (! is_string($row->currency) || ! preg_match('/^[A-Z]{3}$/D', $row->currency)) {
                    $unknown += $row->records;

                    continue;
                }
                $metrics[] = $this->metric('pipeline_expected_value', $row->value, null, $row->currency);
            }
            $metrics[] = $this->metric('pipeline_unknown_currency', $unknown, null, 'opportunities');
            $blocks[] = $this->block('sales_pipeline_current', '/app/crm/pipeline', 'current', $metrics, 'Current open opportunities, overdue recorded follow-ups and inbound requests; late responses include closed records. Expected values are unweighted estimates by recorded currency, not sales, cash, profit or guaranteed future business. Unknown-currency records are excluded from values.');
        }

        if ($selected('cash') && $reports && FinanceAuthorization::allows($user, 'finance.cash.view')) {
            $current = $this->cash->forRange($from, $to);
            $previous = $this->cash->forRange($previousFrom, $previousTo);
            $metrics = [];
            foreach (['opening', 'incoming', 'outgoing', 'net', 'closing', 'pending_in', 'pending_out'] as $key) {
                $metrics[] = $this->metric('cash_'.$key, $current[$key], $previous[$key], $current['currency']);
            }
            $blocks[] = $this->block('cash', '/app/reports/cash-box', 'period', $metrics, 'Recorded cash-box balance in organization currency; not bank balance. Pending cheque positions use current cheque status rather than historical clearing dates.');
        }

        if ($selected('cash') && $this->allowsActualCashFlow($user)) {
            $current = $this->actualCashMetrics($from, $to);
            $previous = $this->actualCashMetrics($previousFrom, $previousTo);
            $metrics = [];
            foreach (array_unique([...array_keys($current), ...array_keys($previous)]) as $currency) {
                foreach (['incoming', 'outgoing', 'net', 'operating_net', 'investing_net', 'financing_net', 'unclassified_net', 'excluded_incoming', 'excluded_outgoing', 'excluded_count', 'bank_issue_count'] as $key) {
                    $unit = match ($key) {
                        'excluded_count' => $currency.' vouchers',
                        'bank_issue_count' => $currency.' bank lines',
                        default => $currency,
                    };
                    $metrics[] = $this->metric('actual_cash_'.$key, $current[$currency][$key] ?? 0, $previous[$currency][$key] ?? 0, $unit);
                }
            }
            $blocks[] = $this->block('actual_cash_flow', '/app/reports/actual-cash-flow', 'period', $metrics, 'Recorded cash plus evidenced bank/settlement movements, once per voucher, by evidence date and currency. Current evidence state, not an immutable historical statement. Unverified, conflicting and noncash instruments are excluded; excluded voucher and bank-line metrics are separate and may overlap, never add them as cash. This is not the complete cash-flow statement, balance or profit and may omit independently recorded payroll, partner, savings and other flows.');
        }

        foreach ([
            ['sales_order_flow', 'sales_order', 'sales', 'operations.sales_orders.view', '/app/reports/order-flow/sales'],
            ['purchase_order_flow', 'purchase_order', 'procurement', 'operations.purchase_orders.view', '/app/reports/order-flow/purchases'],
        ] as [$key, $kind, $section, $permission, $source]) {
            if (! $selected($section) || ! $reports || ! WorkspaceFeaturePermissions::allows($user, $permission)) {
                continue;
            }

            $data = $this->orderFlow->forRange($kind, $from, $to, includeRows: false);
            $metrics = [];
            foreach (['active_orders', 'awaiting', 'overdue', 'without_expected_date', 'uninvoiced', 'missing_lines'] as $total) {
                $metrics[] = $this->metric('order_'.$total, $data['totals'][$total], null, 'orders');
            }
            foreach ($data['currencies'] as $row) {
                foreach (['ordered_value', 'awaiting_value', 'overdue_value', 'uninvoiced_value'] as $value) {
                    $metrics[] = $this->metric('order_'.$value, $row[$value], null, $row['currency']);
                }
            }
            $blocks[] = $this->block($key, $source, 'current', $metrics, 'Current fulfillment and billing status of orders issued in the selected date range, not historical status. Excludes draft and cancelled orders; values use agreed order-line prices, not cash, revenue, expenses or profit.');
        }

        if ($selected('procurement') && $this->allowsContractReport($user)) {
            $data = $this->contracts->summarize($this->tenant->id(), [
                'basis' => 'portfolio', 'status' => 'active', 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            ], includeRows: false);
            $metrics = [
                $this->metric('contract_active', $data['totals']['contracts'], null, 'contracts'),
                $this->metric('contract_renewal_due', $data['totals']['renewal_due'], null, 'contracts'),
                $this->metric('contract_expired_active', $data['totals']['expired_active'], null, 'contracts'),
                $this->metric('contract_overdue_obligations', $data['totals']['overdue_active'], null, 'obligations'),
            ];
            foreach ($data['currencies'] as $row) {
                $metrics[] = $this->metric('contract_face_value', $row['value'], null, $row['currency']);
            }
            $blocks[] = $this->block('contracts_current', '/app/reports/procurement-contracts?basis=portfolio&status=active', 'current', $metrics, 'All currently active contracts regardless of selected dates. Renewal counts include expired active contracts. Overdue counts are pending obligations due before today. Face value is not cash, outstanding liability or actual spending.');
        }

        if ($selected('inventory') && $this->tools->available($user, 'inventory_status')) {
            $data = $this->tools->execute($user, 'inventory_status', ['limit' => 1])['metrics'];
            $blocks[] = $this->block('inventory', '/app/inventory/intelligence', 'current', array_map(
                fn (string $key): array => $this->metric($key, $data[$key], null, 'products'),
                ['tracked_products', 'low_stock_products', 'out_of_stock_products'],
            ), 'Current available stock (on hand minus reserved), not historical stock. No monetary valuation or mixed-unit quantities.');
        }

        if ($selected('staff') && $this->tools->available($user, 'staff_summary')) {
            $data = $this->tools->execute($user, 'staff_summary', [])['totals'];
            $blocks[] = $this->block('staff', '/app/staff/directory', 'current', array_map(
                fn (string $key): array => $this->metric($key, $data[$key], null, 'employees'),
                ['employees', 'active', 'inactive', 'without_department'],
            ), 'Current headcounts only; no individual employee records, payroll or productivity conclusions.');
        }

        if ($selected('production') && $reports && WorkspaceFeaturePermissions::allows($user, 'production.runs.view')) {
            $current = $this->production->forRange($from, $to)['totals'];
            $previous = $this->production->forRange($previousFrom, $previousTo)['totals'];
            $blocks[] = $this->block('production', '/app/reports/production', 'period', [
                $this->metric('production_runs', $current['runs'], $previous['runs'], 'runs'),
                $this->metric('production_products', $current['products'], $previous['products'], 'products'),
            ], 'Posted and unreversed outputs only. Run counts do not measure efficiency, output volume, waste or profit.');
        }

        if ($selected('procurement') && WorkspaceFeaturePermissions::allows($user, 'finance.tenders.view')) {
            $base = DB::table('procurement_tenders')->where('organization_id', $this->tenant->id());
            $current = (clone $base)->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to);
            $previous = (clone $base)->whereDate('created_at', '>=', $previousFrom)->whereDate('created_at', '<=', $previousTo);
            $blocks[] = $this->block('procurement', '/app/purchases/tenders', 'period', [
                $this->metric('tenders_created', $current->count(), $previous->count(), 'tenders'),
            ], 'Tender creation counts; no sealed offers, supplier details or award terms.');
            $blocks[] = $this->block('tenders_current', '/app/purchases/tenders', 'current', [
                $this->metric('open_tenders', (clone $base)->where('status', 'open')->count(), null, 'tenders'),
                $this->metric('expired_open_tenders', (clone $base)->where('status', 'open')->whereDate('deadline', '<', today())->count(), null, 'tenders'),
            ], 'Current open tenders and open tenders past deadline.');
        }

        if ($selected('sales') && $this->allowsSalesMargin($user)) {
            $current = $this->salesMarginMetrics($from, $to);
            $previous = $this->salesMarginMetrics($previousFrom, $previousTo);
            $metrics = [];
            $baseCurrency = strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
            foreach ($current->keys()->merge($previous->keys())->unique()->sort() as $currency) {
                if (! is_string($currency) || ! preg_match('/^[A-Z]{3}$/D', $currency)) {
                    continue;
                }
                $currentRow = $current->get($currency);
                $previousRow = $previous->get($currency);
                foreach (['line_revenue', 'credit_line_amount', 'missing_cost_or_line', 'credit_lines'] as $key) {
                    $unit = in_array($key, ['missing_cost_or_line', 'credit_lines'], true) ? $currency.' rows' : $currency;
                    $metrics[] = $this->metric('margin_'.$key, $currentRow?->{$key} ?? 0, $previousRow?->{$key} ?? 0, $unit);
                }
                if ($currency === $baseCurrency && $currentRow && (int) $currentRow->missing_cost_or_line === 0 && (int) $currentRow->credit_lines === 0) {
                    $previousKnown = $previousRow && (int) $previousRow->missing_cost_or_line === 0 && (int) $previousRow->credit_lines === 0;
                    $metrics[] = $this->metric('margin_snapshot_gross', (float) $currentRow->line_revenue - (float) $currentRow->snapshot_cost, $previousKnown ? (float) $previousRow->line_revenue - (float) $previousRow->snapshot_cost : null, $currency);
                }
            }
            $blocks[] = $this->block('sales_margin_evidence', '/app/reports/studio', 'period', $metrics, 'Posted sales line values after line discounts before tax and recorded credit lines, by currency. Gross margin is only shown for base currency when every sales line has a recorded cost and no credit lines require separate cost treatment. Missing margin is not zero. Not net profit, cash, complete accounting revenue or inventory valuation.');
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'previous_from' => $previousFrom->toDateString(),
            'previous_to' => $previousTo->toDateString(),
            'as_of' => now()->toIso8601String(),
            'focus' => $focus,
            'blocks' => $blocks,
            ...BusinessAdvisorSignals::fromBlocks($blocks),
            'limitations' => [
                'Only selected sources the current user may access are included. Missing blocks are not zero.',
                'Empty invoice groups mean no matching records, not proof of a complete ledger.',
                'No cross-currency summing, net profit, complete reconciliation or cash-flow statements, full general ledger, forecasts or historical inventory/workforce positions in this review.',
            ],
        ];
    }

    /**
     * Fail closed for unknown or newly introduced sources. Saved reviews must
     * re-authorize every source using the same gates as a live snapshot.
     */
    public function allowsSavedSource(User $user, array $source): bool
    {
        $reports = WorkspaceFeaturePermissions::allows($user, 'reports.view');
        $key = $source['key'] ?? null;
        $path = $source['source'] ?? null;

        return match ($key) {
            'sales' => $path === '/app/invoices' && FinanceAuthorization::allows($user, 'finance.sales.view'),
            'sales_margin_evidence' => $path === '/app/reports/studio' && $this->allowsSalesMargin($user),
            'sales_pipeline_activity', 'sales_pipeline_current' => $path === '/app/crm/pipeline'
                && WorkspaceFeaturePermissions::allows($user, 'operations.pipeline.view'),
            'sales_overdue' => FinanceAuthorization::allows($user, 'finance.sales.view')
                && ($path === '/app/invoices' || ($reports && $path === '/app/reports/ar-aging')),
            'purchases' => $path === '/app/invoices/purchases' && FinanceAuthorization::allows($user, 'finance.purchases.view'),
            'purchases_overdue' => FinanceAuthorization::allows($user, 'finance.purchases.view')
                && ($path === '/app/invoices/purchases' || ($reports && $path === '/app/reports/ap-aging')),
            'actual_cash_flow' => $path === '/app/reports/actual-cash-flow' && $this->allowsActualCashFlow($user),
            'cash' => $path === '/app/reports/cash-box' && $reports && FinanceAuthorization::allows($user, 'finance.cash.view'),
            'sales_order_flow' => $path === '/app/reports/order-flow/sales' && $reports
                && WorkspaceFeaturePermissions::allows($user, 'operations.sales_orders.view'),
            'purchase_order_flow' => $path === '/app/reports/order-flow/purchases' && $reports
                && WorkspaceFeaturePermissions::allows($user, 'operations.purchase_orders.view'),
            'contracts_current' => $path === '/app/reports/procurement-contracts?basis=portfolio&status=active'
                && $this->allowsContractReport($user),
            'inventory' => $path === '/app/inventory/intelligence' && $this->tools->available($user, 'inventory_status'),
            'staff' => $path === '/app/staff/directory' && $this->tools->available($user, 'staff_summary'),
            'production' => $path === '/app/reports/production' && $reports && WorkspaceFeaturePermissions::allows($user, 'production.runs.view'),
            'procurement', 'tenders_current' => $path === '/app/purchases/tenders'
                && WorkspaceFeaturePermissions::allows($user, 'finance.tenders.view'),
            default => false,
        };
    }

    private function allowsSalesMargin(User $user): bool
    {
        foreach (['reports.view', 'reports.studio.view', 'reports.studio.run', 'finance.sales.view', 'inventory.view', 'products.view'] as $permission) {
            if (! WorkspaceFeaturePermissions::allows($user, $permission)) {
                return false;
            }
        }

        return true;
    }

    private function salesMarginMetrics(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('financial_documents as doc')->where('doc.organization_id', $this->tenant->id())
            ->leftJoin('financial_document_lines as line', function ($join): void {
                $join->on('line.financial_document_id', '=', 'doc.id')->on('line.organization_id', '=', 'doc.organization_id');
            })
            ->whereIn('doc.kind', ['sale_invoice', 'sale_credit_note'])->whereIn('doc.status', IncomeStatementService::LIVE_STATUSES)
            ->where('doc.issue_date', '>=', $from->toDateString())->where('doc.issue_date', '<', $to->addDay()->toDateString())
            ->selectRaw('doc.currency')
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_invoice' THEN COALESCE(line.line_subtotal - line.line_discount, 0) ELSE 0 END) as line_revenue")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_credit_note' THEN COALESCE(line.line_subtotal - line.line_discount, 0) ELSE 0 END) as credit_line_amount")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_invoice' AND (line.id IS NULL OR (line.quantity <> 0 AND COALESCE(line.cost_price_snapshot, 0) <= 0)) THEN 1 ELSE 0 END) as missing_cost_or_line")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_invoice' THEN COALESCE(line.cost_price_snapshot * line.quantity, 0) ELSE 0 END) as snapshot_cost")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_credit_note' THEN 1 ELSE 0 END) as credit_lines")
            ->groupBy('doc.currency')->get()->keyBy('currency');
    }

    private function allowsContractReport(User $user): bool
    {
        return WorkspaceFeaturePermissions::allows($user, 'reports.view')
            && WorkspaceFeaturePermissions::allows($user, 'reports.contracts.view')
            && WorkspaceFeaturePermissions::allows($user, 'finance.contracts.view');
    }

    private function allowsActualCashFlow(User $user): bool
    {
        foreach (['reports.actual_cash_flow.view', 'reports.view', 'finance.cash.view', 'finance.reconciliation.view'] as $permission) {
            if (! WorkspaceFeaturePermissions::allows($user, $permission)) {
                return false;
            }
        }

        return true;
    }

    /** Only numeric aggregates enter the snapshot, never voucher IDs, names, branch labels or bank descriptions. */
    private function actualCashMetrics(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $data = $this->actualCashFlow->summarize($this->tenant->id(), ['from' => $from->toDateString(), 'to' => $to->toDateString()], includeRows: false);
        $result = [];
        foreach ($data['totals'] as $row) {
            if (! preg_match('/^[A-Z]{3}$/D', $row['currency'])) {
                continue;
            }
            foreach (['incoming', 'outgoing', 'net'] as $key) {
                $result[$row['currency']][$key] = $row[$key];
            }
        }
        foreach ($data['groups'] as $row) {
            if (! preg_match('/^[A-Z]{3}$/D', $row['currency'])) {
                continue;
            }
            $key = $row['class'].'_net';
            $result[$row['currency']][$key] = round(($result[$row['currency']][$key] ?? 0) + $row['net'], 4);
        }
        foreach ($data['excluded'] as $row) {
            if (! preg_match('/^[A-Z]{3}$/D', $row['currency'])) {
                continue;
            }
            $key = 'excluded_'.$row['direction'];
            $result[$row['currency']][$key] = round(($result[$row['currency']][$key] ?? 0) + $row['amount'], 4);
            $result[$row['currency']]['excluded_count'] = ($result[$row['currency']]['excluded_count'] ?? 0) + $row['count'];
        }
        foreach ($data['bank_issues'] as $row) {
            if (! preg_match('/^[A-Z]{3}$/D', $row->currency)) {
                continue;
            }
            $result[$row->currency]['bank_issue_count'] = ($result[$row->currency]['bank_issue_count'] ?? 0) + $row->count;
        }
        ksort($result);

        return $result;
    }

    private function invoices(string $kind, CarbonImmutable $from, CarbonImmutable $to)
    {
        return FinancialDocument::query()
            ->where('organization_id', $this->tenant->id())
            ->where('kind', $kind)
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid'])
            ->where('issue_date', '>=', $from->toDateString())
            ->where('issue_date', '<', $to->addDay()->toDateString())
            ->groupBy('currency')
            ->selectRaw('currency, count(*) as invoice_count, sum(total) as invoiced_total')
            ->get()->keyBy('currency');
    }

    private function metric(string $key, int|float|string $current, int|float|string|null $previous, string $unit): array
    {
        return ['key' => $key, 'current' => (float) $current, 'previous' => $previous === null ? null : (float) $previous, 'unit' => $unit];
    }

    private function block(string $key, string $source, string $timing, array $metrics, string $note): array
    {
        return compact('key', 'source', 'timing', 'metrics', 'note');
    }
}
