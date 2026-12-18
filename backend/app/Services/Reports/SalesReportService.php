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
     *     currency: string,
     *     available_currencies: list<string>,
     *     totals: array<string, float|int>,
     *     months: list<array{month: string, revenue: float, invoices: int}>,
     *     customers: list<array<string, mixed>>,
     *     products: list<array<string, mixed>>
     * }
     */
    public function forRange(CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null): array
    {
        $currency = SalesReportCurrency::resolve($currency);
        $lines = fn () => DB::table('financial_document_lines as l')
            ->join('financial_documents as d', function ($join): void {
                $join->on('d.id', '=', 'l.financial_document_id')->on('d.organization_id', '=', 'l.organization_id');
            })
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'sale_invoice')
            ->where('d.currency', $currency)
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->where('d.issue_date', '>=', $from->toDateString())
            ->where('d.issue_date', '<', $to->addDay()->toDateString());

        $revenue = 'sum(l.line_subtotal - l.line_discount)';

        $totals = $lines()
            ->selectRaw("$revenue as revenue, sum(l.line_subtotal) as gross, sum(l.line_discount) as line_discounts, count(distinct d.id) as invoices")
            ->first();

        $afterSale = (float) DB::table('party_adjustments')
            ->where('organization_id', $this->tenant->id())
            ->where('status', 'posted')
            ->where('currency', $currency)
            ->whereNull('offset_group')
            ->where('side', 'customer')
            ->where('direction', 'we_owe')
            ->where('adjustment_date', '>=', $from->toDateString())
            ->where('adjustment_date', '<', $to->addDay()->toDateString())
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
            ->leftJoin('parties as p', function ($join): void {
                $join->on('p.id', '=', 'd.party_id')->on('p.organization_id', '=', 'd.organization_id');
            })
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
            ->leftJoin('products as pr', function ($join): void {
                $join->on('pr.id', '=', 'l.product_id')->on('pr.organization_id', '=', 'd.organization_id');
            })
            ->selectRaw("coalesce(l.product_id, 0) as entity_id, max(case when l.product_id is not null then coalesce(pr.name, l.description) else '' end) as name, $revenue as revenue, sum(l.quantity) as quantity, count(distinct nullif(trim(l.unit_snapshot), '')) as unit_count, count(nullif(trim(l.unit_snapshot), '')) as known_units, count(*) as line_count, max(nullif(trim(l.unit_snapshot), '')) as unit")
            ->groupBy('entity_id')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->entity_id,
                'name' => (string) ($row->name ?? ''),
                'revenue' => round((float) $row->revenue, 2),
                'quantity' => (int) $row->entity_id > 0 && (int) $row->unit_count === 1 && (int) $row->known_units === (int) $row->line_count ? round((float) $row->quantity, 2) : null,
                'unit' => (int) $row->entity_id > 0 && (int) $row->unit_count === 1 && (int) $row->known_units === (int) $row->line_count ? $row->unit : null,
            ])
            ->all();

        $revenueTotal = (float) ($totals->revenue ?? 0);
        $invoices = (int) ($totals->invoices ?? 0);

        return [
            'currency' => $currency,
            'available_currencies' => SalesReportCurrency::available(),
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
