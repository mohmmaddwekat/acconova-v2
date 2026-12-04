<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How much discount went out, to whom, and on what.
 */
class DiscountReportService
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array<string, mixed>
     */
    public function forRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $lines = fn () => DB::table('financial_document_lines as l')
            ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'sale_invoice')
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->whereBetween('d.issue_date', [$from->toDateString(), $to->toDateString()]);

        $overall = $lines()->selectRaw('coalesce(sum(l.line_subtotal), 0) as gross, coalesce(sum(l.line_discount), 0) as discount')->first();

        $afterSale = DB::table('party_adjustments')
            ->where('organization_id', $this->tenant->id())
            ->where('status', 'posted')
            ->whereNull('offset_group')
            ->where('side', 'customer')
            ->where('direction', 'we_owe')
            ->whereBetween('adjustment_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('party_id, sum(amount) as total')
            ->groupBy('party_id')
            ->pluck('total', 'party_id');

        $gross = (float) $overall->gross;
        $onInvoices = (float) $overall->discount;
        $afterSaleTotal = (float) $afterSale->sum();
        $average = $gross > 0 ? ($onInvoices + $afterSaleTotal) / $gross * 100 : 0.0;

        $customers = $lines()
            ->leftJoin('parties as p', 'p.id', '=', 'd.party_id')
            ->selectRaw("coalesce(d.party_id, 0) as entity_id, max(coalesce(nullif(p.company_name, ''), p.name)) as name, sum(l.line_subtotal) as gross, sum(l.line_discount) as discount")
            ->groupBy('entity_id')
            ->get()
            ->map(function ($row) use ($afterSale, $average): array {
                $discount = (float) $row->discount + (float) ($afterSale[(int) $row->entity_id] ?? 0);
                $percent = (float) $row->gross > 0 ? $discount / (float) $row->gross * 100 : 0.0;

                return [
                    'id' => (int) $row->entity_id,
                    'name' => (string) ($row->name ?? ''),
                    'gross' => round((float) $row->gross, 2),
                    'discount' => round($discount, 2),
                    'percent' => round($percent, 1),
                    'above_average' => $discount > 0 && $percent > $average * 1.5,
                ];
            })
            ->filter(fn (array $row): bool => $row['discount'] > 0)
            ->sortByDesc('discount')
            ->take(15)
            ->values()
            ->all();

        $products = $lines()
            ->leftJoin('products as pr', 'pr.id', '=', 'l.product_id')
            ->selectRaw('coalesce(l.product_id, 0) as entity_id, max(coalesce(pr.name, l.description)) as name, sum(l.line_subtotal) as gross, sum(l.line_discount) as discount')
            ->groupBy('entity_id')
            ->havingRaw('sum(l.line_discount) > 0')
            ->orderByDesc('discount')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->entity_id,
                'name' => (string) ($row->name ?? ''),
                'gross' => round((float) $row->gross, 2),
                'discount' => round((float) $row->discount, 2),
                'percent' => (float) $row->gross > 0 ? round((float) $row->discount / (float) $row->gross * 100, 1) : 0.0,
            ])
            ->all();

        $months = $lines()
            ->selectRaw('substr(d.issue_date, 1, 7) as month, sum(l.line_subtotal) as gross, sum(l.line_discount) as discount')
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->map(fn ($row): array => [
                'month' => (string) $row->month,
                'gross' => round((float) $row->gross, 2),
                'discount' => round((float) $row->discount, 2),
                'percent' => (float) $row->gross > 0 ? round((float) $row->discount / (float) $row->gross * 100, 1) : 0.0,
            ])
            ->all();

        return [
            'totals' => [
                'gross' => round($gross, 2),
                'on_invoices' => round($onInvoices, 2),
                'after_sale' => round($afterSaleTotal, 2),
                'total' => round($onInvoices + $afterSaleTotal, 2),
                'percent' => round($average, 1),
            ],
            'customers' => $customers,
            'products' => $products,
            'months' => $months,
        ];
    }
}
