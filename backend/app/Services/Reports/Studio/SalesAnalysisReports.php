<?php

namespace App\Services\Reports\Studio;

use App\Services\Reports\DiscountReportService;
use App\Services\Reports\IncomeStatementService;
use App\Services\Reports\SalesReportCurrency;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Studio reports on sales, discounts, returns and customer concentration.
 */
class SalesAnalysisReports
{
    public function salesPerformance(Carbon $from, Carbon $to, ?string $currency): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve($currency);
        $until = $to->copy()->addDay()->toDateString();
        // Aggregate line evidence per document first. SUM(DISTINCT amount) incorrectly
        // drops separate invoices with equal values; joining raw lines multiplies them.
        $lineTotals = DB::table('financial_document_lines as line')
            ->join('financial_documents as invoice', function ($join): void {
                $join->on('invoice.id', '=', 'line.financial_document_id')->on('invoice.organization_id', '=', 'line.organization_id');
            })
            ->where('line.organization_id', $org)
            ->where('invoice.kind', 'sale_invoice')
            ->where('invoice.currency', $currency)
            ->whereIn('invoice.status', IncomeStatementService::LIVE_STATUSES)
            ->where('invoice.issue_date', '>=', $from->toDateString())
            ->where('invoice.issue_date', '<', $until)
            ->selectRaw('line.financial_document_id, count(*) as line_count')
            ->selectRaw('sum(case when line.quantity <> 0 and coalesce(line.cost_price_snapshot, 0) <= 0 then 1 else 0 end) as missing_costs')
            ->selectRaw('sum(line.line_subtotal - line.line_discount - (coalesce(line.cost_price_snapshot, 0) * line.quantity)) as snapshot_margin')
            ->groupBy('line.financial_document_id');

        $rows = DB::table('financial_documents as doc')
            ->leftJoin('users as user', 'user.id', '=', 'doc.created_by')
            ->leftJoinSub($lineTotals, 'line_totals', 'line_totals.financial_document_id', '=', 'doc.id')
            ->where('doc.organization_id', $org)
            ->where('doc.kind', 'sale_invoice')
            ->where('doc.currency', $currency)
            ->whereIn('doc.status', IncomeStatementService::LIVE_STATUSES)
            ->where('doc.issue_date', '>=', $from->toDateString())
            ->where('doc.issue_date', '<', $until)
            ->selectRaw('doc.created_by as employee_id')
            ->selectRaw("COALESCE(user.name, 'Unassigned') as employee")
            ->selectRaw('count(*) as deals, sum(doc.total) as sales, sum(doc.discount_total) as discounts, sum(doc.paid_total) as collections, avg(doc.total) as average_deal')
            ->selectRaw('sum(coalesce(line_totals.snapshot_margin, 0)) as gross_profit')
            ->selectRaw('sum(case when coalesce(line_totals.line_count, 0) = 0 or coalesce(line_totals.missing_costs, 0) > 0 then 1 else 0 end) as invoices_missing_cost')
            ->groupBy('doc.created_by', 'user.name')
            ->orderByDesc('sales')
            ->get()
            ->map(function ($row) use ($org, $from, $to, $until, $currency): array {
                $returns = (float) DB::table('financial_documents')
                    ->where('organization_id', $org)
                    ->where('kind', 'sale_credit_note')
                    ->where('currency', $currency)
                    ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
                    ->where('created_by', $row->employee_id)
                    ->where('issue_date', '>=', $from->toDateString())
                    ->where('issue_date', '<', $until)
                    ->sum('total');

                // Only an explicitly currency-denominated employee target for
                // this exact period can be compared to sales; not a workspace
                // target assigned to every employee, or a partial-period goal.
                $target = $row->employee_id ? DB::table('report_dimension_targets')
                    ->where('organization_id', $org)
                    ->where('dimension_type', 'employee')
                    ->where('dimension_id', $row->employee_id)
                    ->where('metric', 'sales')
                    ->where('currency', $currency)
                    ->whereDate('period_start', $from->toDateString())
                    ->whereDate('period_end', $to->toDateString())
                    ->value('target_value') : null;
                $target = $target === null ? null : (float) $target;
                $sales = (float) $row->sales;

                return [
                    'employee_id' => (int) ($row->employee_id ?? 0),
                    'employee' => $row->employee,
                    'currency' => $currency,
                    'sales' => $sales,
                    'gross_profit' => $currency === SalesReportCurrency::resolve(null) && (int) $row->invoices_missing_cost === 0 ? (float) $row->gross_profit : null,
                    'invoices_missing_cost' => (int) $row->invoices_missing_cost,
                    'average_deal' => (float) $row->average_deal,
                    'collections' => (float) $row->collections,
                    'discounts' => (float) $row->discounts,
                    'returns' => $returns,
                    'deals' => (int) $row->deals,
                    'target' => $target,
                    'target_achievement_percent' => $target !== null && $target > 0 ? ($sales / $target) * 100 : null,
                ];
            });

        return [
            'columns' => [
                'employee',
                'currency',
                'sales',
                'gross_profit',
                'invoices_missing_cost',
                'average_deal',
                'collections',
                'discounts',
                'returns',
                'deals',
                'target',
                'target_achievement_percent',
            ],
            'rows' => $rows,
            'available_currencies' => SalesReportCurrency::available(),
            'meta' => [
                'currency' => $currency,
                'target_scope' => 'employee_exact_period_and_currency',
                'sales_basis' => 'live_invoice_total_including_tax_before_returns',
                'collections_basis' => 'recorded_invoice_paid_total_not_cash',
                'profit_basis' => 'invoice_line_snapshot_margin_base_currency_before_returns_and_expenses',
            ],
        ];
    }

    public function discountAnalysis(Carbon $from, Carbon $to, ?string $currency = null): array
    {
        $report = app(DiscountReportService::class)->forRange($from->toImmutable()->startOfDay(), $to->toImmutable()->startOfDay(), $currency);

        // Invoice line reductions and standalone after-sale adjustments are
        // deliberately separate. No causal claim about volumes or profit.
        return [
            'columns' => ['currency', 'gross_before_discount', 'discounts', 'after_sale_adjustments', 'invoice_discount_percent'],
            'rows' => [[
                'currency' => $report['currency'],
                'gross_before_discount' => $report['totals']['gross'],
                'discounts' => $report['totals']['on_invoices'],
                'after_sale_adjustments' => $report['totals']['after_sale'],
                'invoice_discount_percent' => $report['totals']['gross'] > 0 ? $report['totals']['on_invoices'] / $report['totals']['gross'] * 100 : null,
            ]],
            'available_currencies' => $report['available_currencies'],
            'meta' => ['currency' => $report['currency']],
        ];
    }

    public function documentCurrencies(): array
    {
        return DB::table('financial_documents')
            ->where('organization_id', app(TenantContext::class)->id())
            ->whereIn('kind', ['sale_invoice', 'purchase_invoice', 'sale_credit_note', 'purchase_credit_note'])
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->distinct()->pluck('currency')->push(SalesReportCurrency::resolve(null))
            ->filter(fn ($code): bool => is_string($code) && preg_match('/^[A-Z]{3}$/D', $code) === 1)
            ->unique()->sort()->values()->all();
    }

    public function returnsAnalysis(Carbon $from, Carbon $to, ?string $currency): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve($currency);
        $until = $to->copy()->addDay()->toDateString();

        $credits = DB::table('financial_documents as doc')
            ->leftJoin('parties as party', function ($join): void {
                $join->on('party.id', '=', 'doc.party_id')->on('party.organization_id', '=', 'doc.organization_id');
            })
            ->where('doc.organization_id', $org)
            ->where('doc.currency', $currency)
            ->whereIn('doc.kind', ['sale_credit_note', 'purchase_credit_note'])
            ->where('doc.issue_date', '>=', $from->toDateString())
            ->where('doc.issue_date', '<', $until)
            ->whereIn('doc.status', IncomeStatementService::LIVE_STATUSES)
            ->selectRaw('doc.kind')
            ->selectRaw("COALESCE(party.company_name, party.name, 'Unassigned') as party")
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(doc.total) as amount')
            ->groupBy('doc.kind', 'doc.party_id', 'party.company_name', 'party.name')
            ->get()
            ->map(fn ($row): array => [
                'kind' => $row->kind,
                'party' => $row->party,
                'reason' => null,
                'status' => 'posted',
                'count' => (int) $row->count,
                'amount' => (float) $row->amount,
            ]);

        // A request's original invoice total is not a refund amount. Request
        // quantities can combine incompatible products and units, too.
        $requests = DB::table('return_requests as request')
            ->leftJoin('parties as party', function ($join): void {
                $join->on('party.id', '=', 'request.party_id')->on('party.organization_id', '=', 'request.organization_id');
            })
            ->join('financial_documents as source', function ($join): void {
                $join->on('source.id', '=', 'request.financial_document_id')->on('source.organization_id', '=', 'request.organization_id');
            })
            ->where('request.organization_id', $org)
            ->where('source.currency', $currency)
            ->where('request.created_at', '>=', $from->toDateString())
            ->where('request.created_at', '<', $until)
            ->selectRaw('request.kind, request.status, request.reason')
            ->selectRaw("COALESCE(party.company_name, party.name, 'Unassigned') as party")
            ->selectRaw('COUNT(*) as count')
            ->groupBy('request.kind', 'request.status', 'request.reason', 'request.party_id', 'party.company_name', 'party.name')
            ->get()
            ->map(fn ($row): array => [
                'kind' => $row->kind.'_request',
                'party' => $row->party,
                'reason' => $row->reason,
                'status' => $row->status,
                'count' => (int) $row->count,
                'amount' => null,
            ]);

        $sales = (float) DB::table('financial_documents')
            ->where('organization_id', $org)->where('kind', 'sale_invoice')->where('currency', $currency)
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->where('issue_date', '>=', $from->toDateString())->where('issue_date', '<', $until)
            ->sum('total');
        $creditsAmount = (float) $credits->where('kind', 'sale_credit_note')->sum('amount');

        return [
            'columns' => ['kind', 'party', 'reason', 'status', 'count', 'amount', 'currency'],
            'rows' => $credits->sortByDesc('amount')->concat($requests)
                ->map(fn (array $row): array => [...$row, 'currency' => $currency])->values(),
            'available_currencies' => $this->documentCurrencies(),
            'meta' => [
                'currency' => $currency,
                'sales_invoice_total' => $sales,
                'sales_credit_note_total' => $creditsAmount,
                'sales_credit_to_invoice_percent' => $sales > 0 ? $creditsAmount / $sales * 100 : null,
                'basis' => 'posted_credit_note_totals_including_tax_not_cash_refunds',
                'request_basis' => 'counts_by_status_not_additive_to_credit_notes',
            ],
        ];
    }

    public function salesTotal(Carbon $from, Carbon $to, ?string $currency = null): float
    {
        return (float) DB::table('financial_documents')->where('organization_id', app(TenantContext::class)->id())
            ->where('kind', 'sale_invoice')->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->where('currency', SalesReportCurrency::resolve($currency))
            ->where('issue_date', '>=', $from->toDateString())
            ->where('issue_date', '<', $to->copy()->addDay()->toDateString())->sum('total');
    }

    public function topBottom(
        Carbon $from,
        Carbon $to,
        int $limit,
        string $dimension,
        string $metric,
    ): array {
        $rows = $this->analysisRows($from, $to, $dimension)->filter(fn (array $row): bool => isset($row[$metric]));
        $top = $rows
            ->sortByDesc(fn (array $row): float => (float) ($row[$metric] ?? 0))
            ->take($limit)
            ->values()
            ->map(fn (array $row): array => ['rank_type' => 'Top', ...$row]);

        $bottom = $rows
            ->sortBy(fn (array $row): float => (float) ($row[$metric] ?? 0))
            ->take($limit)
            ->values()
            ->map(fn (array $row): array => ['rank_type' => 'Bottom', ...$row]);

        return [
            'columns' => [
                'rank_type',
                'dimension',
                $metric,
                'revenue',
                'gross_profit',
                'margin_percent',
                'quantity',
            ],
            'rows' => $top->concat($bottom)->values(),
            'meta' => [
                'dimension' => $dimension,
                'metric' => $metric,
            ],
        ];
    }

    public function pareto(
        Carbon $from,
        Carbon $to,
        string $dimension,
        string $metric,
    ): array {
        $rows = $this->analysisRows($from, $to, $dimension)
            ->filter(fn (array $row): bool => isset($row[$metric]))
            ->sortByDesc(fn (array $row): float => (float) ($row[$metric] ?? 0))
            ->values();

        $total = (float) $rows->sum(fn (array $row): float => max(0, (float) ($row[$metric] ?? 0)));
        $running = 0.0;

        $out = $rows->map(function (array $row) use (&$running, $total, $metric): array {
            $running += max(0, (float) ($row[$metric] ?? 0));

            return [
                ...$row,
                'cumulative_percent' => $total == 0.0
                    ? 0
                    : ($running / $total) * 100,
            ];
        });

        $contributors = 0;
        foreach ($out as $row) {
            $contributors++;
            if ((float) $row['cumulative_percent'] >= 80) {
                break;
            }
        }

        return [
            'columns' => [
                'dimension',
                $metric,
                'cumulative_percent',
            ],
            'rows' => $out,
            'meta' => [
                'dimension' => $dimension,
                'metric' => $metric,
                'contributors_to_80' => min($contributors, $out->count()),
                'total_entities' => $out->count(),
                'contributor_percent' => $out->count() === 0
                    ? 0
                    : (min($contributors, $out->count()) / $out->count()) * 100,
            ],
        ];
    }

    public function concentrationRisk(
        Carbon $from,
        Carbon $to,
        string $dimension,
        string $metric,
    ): array {
        $rows = $this->analysisRows($from, $to, $dimension)->filter(fn (array $row): bool => isset($row[$metric]));
        $total = (float) $rows->sum(fn (array $row): float => max(0, (float) ($row[$metric] ?? 0)));

        $out = $rows
            ->map(function (array $row) use ($total, $metric): array {
                $value = max(0, (float) ($row[$metric] ?? 0));

                return [
                    'dimension' => $row['dimension'],
                    $metric => $value,
                    'share_percent' => $total == 0.0
                        ? 0
                        : ($value / $total) * 100,
                ];
            })
            ->sortByDesc('share_percent')
            ->values();

        return [
            'columns' => ['dimension', $metric, 'share_percent'],
            'rows' => $out,
            'meta' => [
                'dimension' => $dimension,
                'metric' => $metric,
                'largest_share_percent' => (float) ($out->first()['share_percent'] ?? 0),
            ],
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function analysisRows(
        Carbon $from,
        Carbon $to,
        string $dimension,
    ) {
        if ($dimension === 'supplier') {
            return collect(app(InventoryAndSupplierReports::class)->supplierPerformance($from, $to)['rows'])
                ->map(fn ($row): array => [
                    'dimension' => $row['supplier'] ?? $row->supplier ?? 'Unassigned',
                    'revenue' => (float) ($row['purchases'] ?? $row->purchases ?? 0),
                    'gross_profit' => null,
                    'margin_percent' => null,
                    'quantity' => null,
                    'discounts' => null,
                    'outstanding' => $row['outstanding'] ?? $row->outstanding ?? null,
                ])
                ->values();
        }

        return collect(app(FinancialAnalysisReports::class)->profitability($from, $to, $dimension)['rows'])
            ->map(fn ($row): array => [
                ...((array) $row),
                'outstanding' => null,
            ])
            ->values();
    }

    public function scenario(Carbon $from, Carbon $to, array $scenario): array
    {
        $base = collect(app(FinancialAnalysisReports::class)->profitability($from, $to, 'customer')['rows']);
        $sales = (float) $base->sum('net_revenue');
        $cost = $base->contains(fn (array $row): bool => $row['cost'] === null) ? null : (float) $base->sum('cost');
        $salesRate = 1 + ((float) ($scenario['sales_percent'] ?? 0) / 100);
        $costRate = 1 + ((float) ($scenario['cost_percent'] ?? 0) / 100);
        $fxRate = 1 + ((float) ($scenario['currency_percent'] ?? 0) / 100);
        $scenarioSales = $sales * $salesRate * $fxRate;
        $scenarioCost = $cost === null ? null : $cost * $costRate * $fxRate;

        return ['columns' => ['case', 'sales', 'cost', 'profit', 'margin_percent'], 'rows' => [
            ['case' => 'Baseline', 'sales' => $sales, 'cost' => $cost, 'profit' => $cost === null ? null : $sales - $cost, 'margin_percent' => $cost === null || $sales <= 0 ? null : (($sales - $cost) / $sales) * 100],
            ['case' => 'Scenario', 'sales' => $scenarioSales, 'cost' => $scenarioCost, 'profit' => $scenarioCost === null ? null : $scenarioSales - $scenarioCost, 'margin_percent' => $scenarioCost === null || $scenarioSales <= 0 ? null : (($scenarioSales - $scenarioCost) / $scenarioSales) * 100],
        ]];
    }
}
