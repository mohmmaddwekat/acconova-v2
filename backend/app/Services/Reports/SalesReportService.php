<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sales over a range: how much, month by month, to whom, of what, and how much discount went with it.
 */
class SalesReportService
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array{
     *     totals: array<string, float|int>,
     *     months: list<array{month: string, revenue: float, invoices: int}>,
     *     customers: list<array<string, mixed>>,
     *     products: list<array<string, mixed>>
     * }
     */
    public function forRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $lines = fn () => DB::table('financial_document_lines as l')
            ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'sale_invoice')
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->whereBetween('d.issue_date', [$from->toDateString(), $to->toDateString()]);

        $revenue = 'sum(l.line_subtotal - l.line_discount)';

        $totals = $lines()
            ->selectRaw("$revenue as revenue, sum(l.line_subtotal) as gross, sum(l.line_discount) as line_discounts, count(distinct d.id) as invoices")
            ->first();

        $afterSale = (float) DB::table('party_adjustments')
            ->where('organization_id', $this->tenant->id())
            ->where('status', 'posted')
            ->whereNull('offset_group')
            ->where('side', 'customer')
            ->where('direction', 'we_owe')
            ->whereBetween('adjustment_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount');

        $months = $lines()
            ->selectRaw("substr(d.issue_date, 1, 7) as month, $revenue as revenue, count(distinct d.id) as invoices")
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->map(fn ($row): array => [
                'month' => (string) $row->month,
                'revenue' => round((float) $row->revenue, 2),
                'invoices' => (int) $row->invoices,
            ])
            ->all();

        $customers = $lines()
            ->leftJoin('parties as p', 'p.id', '=', 'd.party_id')
            ->selectRaw("coalesce(d.party_id, 0) as entity_id, max(coalesce(nullif(p.company_name, ''), p.name)) as name, $revenue as revenue, count(distinct d.id) as invoices")
            ->groupBy('entity_id')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->entity_id,
                'name' => (string) ($row->name ?? ''),
                'revenue' => round((float) $row->revenue, 2),
                'invoices' => (int) $row->invoices,
            ])
            ->all();

        $products = $lines()
            ->leftJoin('products as pr', 'pr.id', '=', 'l.product_id')
            ->selectRaw("coalesce(l.product_id, 0) as entity_id, max(coalesce(pr.name, l.description)) as name, $revenue as revenue, sum(l.quantity) as quantity")
            ->groupBy('entity_id')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->entity_id,
                'name' => (string) ($row->name ?? ''),
                'revenue' => round((float) $row->revenue, 2),
                'quantity' => round((float) $row->quantity, 2),
            ])
            ->all();

        $revenueTotal = (float) ($totals->revenue ?? 0);
        $invoices = (int) ($totals->invoices ?? 0);

        return [
            'totals' => [
                'revenue' => round($revenueTotal, 2),
                'gross' => round((float) ($totals->gross ?? 0), 2),
                'line_discounts' => round((float) ($totals->line_discounts ?? 0), 2),
                'after_sale_discounts' => round($afterSale, 2),
                'invoices' => $invoices,
                'average_invoice' => $invoices > 0 ? round($revenueTotal / $invoices, 2) : 0.0,
            ],
            'months' => $months,
            'customers' => $customers,
            'products' => $products,
        ];
    }
}
