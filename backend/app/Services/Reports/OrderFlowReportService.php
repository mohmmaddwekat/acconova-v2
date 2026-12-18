<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Current fulfillment and invoice position of orders issued in the selected period.
 * Monetary values are order-line quantities multiplied by agreed unit prices.
 * Do not combine currencies, mixed product quantities, invoices, actual cash or profit.
 */
final class OrderFlowReportService
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function forRange(string $kind, CarbonImmutable $from, CarbonImmutable $to, bool $includeRows = true): array
    {
        $organization = $this->tenant->id();
        $today = today()->toDateString();
        $cohort = DB::table('trade_documents as d')
            ->where('d.organization_id', $organization)
            ->where('d.kind', $kind)
            ->where('d.issue_date', '>=', $from->toDateString())->where('d.issue_date', '<', $to->addDay()->toDateString());

        $statuses = (clone $cohort)->selectRaw('d.status, count(*) as orders')
            ->groupBy('d.status')->pluck('orders', 'status')
            ->map(fn ($count): int => (int) $count)->all();

        // Each line is evaluated independently; e.g. kilograms and pieces are never added.
        $lines = DB::table('trade_document_lines as l')
            ->join('trade_documents as order_doc', function ($join): void {
                $join->on('order_doc.id', '=', 'l.trade_document_id')
                    ->on('order_doc.organization_id', '=', 'l.organization_id');
            })
            ->where('l.organization_id', $organization)
            ->where('order_doc.kind', $kind)
            ->where('order_doc.issue_date', '>=', $from->toDateString())->where('order_doc.issue_date', '<', $to->addDay()->toDateString())
            ->groupBy('l.trade_document_id')
            ->selectRaw('l.trade_document_id, count(*) as line_count')
            ->selectRaw('sum(l.quantity * l.unit_price) as ordered_value')
            ->selectRaw('sum(case when l.quantity - l.fulfilled_quantity > 0.00005 then 1 else 0 end) as awaiting_lines')
            ->selectRaw('sum(case when l.fulfilled_quantity - l.invoiced_quantity > 0.00005 then 1 else 0 end) as uninvoiced_lines')
            ->selectRaw('sum(case when l.quantity - l.fulfilled_quantity > 0.00005 then (l.quantity - l.fulfilled_quantity) * l.unit_price else 0 end) as awaiting_value')
            ->selectRaw('sum(case when l.fulfilled_quantity - l.invoiced_quantity > 0.00005 then (l.fulfilled_quantity - l.invoiced_quantity) * l.unit_price else 0 end) as uninvoiced_value');

        $active = (clone $cohort)->whereIn('d.status', ['confirmed', 'partial', 'partial_invoiced', 'fulfilled', 'invoiced'])
            ->leftJoinSub($lines, 'line_totals', fn ($join) => $join->on('line_totals.trade_document_id', '=', 'd.id'));

        $summary = (clone $active)
            ->selectRaw('count(*) as active_orders')
            ->selectRaw('sum(case when coalesce(line_totals.awaiting_lines, 0) > 0 then 1 else 0 end) as awaiting')
            ->selectRaw('sum(case when coalesce(line_totals.awaiting_lines, 0) > 0 and d.expected_on < ? then 1 else 0 end) as overdue', [$today])
            ->selectRaw('sum(case when coalesce(line_totals.awaiting_lines, 0) > 0 and d.expected_on is null then 1 else 0 end) as without_expected_date')
            ->selectRaw('sum(case when coalesce(line_totals.uninvoiced_lines, 0) > 0 then 1 else 0 end) as uninvoiced')
            ->selectRaw('sum(case when line_totals.line_count is null then 1 else 0 end) as missing_lines')
            ->first();

        $currencies = (clone $active)->groupBy('d.currency')->orderBy('d.currency')
            ->selectRaw('d.currency, sum(coalesce(line_totals.ordered_value, 0)) as ordered_value, sum(coalesce(line_totals.awaiting_value, 0)) as awaiting_value, sum(coalesce(line_totals.uninvoiced_value, 0)) as uninvoiced_value')
            ->selectRaw('sum(case when d.expected_on < ? then coalesce(line_totals.awaiting_value, 0) else 0 end) as overdue_value', [$today])
            ->get()->map(fn ($row): array => [
                'currency' => $row->currency,
                'ordered_value' => round((float) $row->ordered_value, 4),
                'awaiting_value' => round((float) $row->awaiting_value, 4),
                'overdue_value' => round((float) $row->overdue_value, 4),
                'uninvoiced_value' => round((float) $row->uninvoiced_value, 4),
            ])->values();

        $rows = $includeRows ? (clone $active)
            ->leftJoin('parties as party', function ($join): void {
                $join->on('party.id', '=', 'd.party_id')->on('party.organization_id', '=', 'd.organization_id');
            })
            ->select('d.id', 'd.number', 'd.status', 'd.issue_date', 'd.expected_on', 'd.currency', 'party.name', 'party.company_name')
            ->addSelect('line_totals.line_count', 'line_totals.awaiting_lines', 'line_totals.uninvoiced_lines', 'line_totals.ordered_value', 'line_totals.awaiting_value', 'line_totals.uninvoiced_value')
            ->orderByRaw('case when coalesce(line_totals.awaiting_lines, 0) > 0 and d.expected_on < ? then 0 when coalesce(line_totals.uninvoiced_lines, 0) > 0 then 1 when coalesce(line_totals.awaiting_lines, 0) > 0 then 2 else 3 end', [$today])
            ->orderByDesc('d.id')->limit(501)->get() : collect();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'as_of' => $today,
            'statuses' => $statuses,
            'totals' => [
                'active_orders' => (int) $summary->active_orders,
                'awaiting' => (int) $summary->awaiting,
                'overdue' => (int) $summary->overdue,
                'without_expected_date' => (int) $summary->without_expected_date,
                'uninvoiced' => (int) $summary->uninvoiced,
                'missing_lines' => (int) $summary->missing_lines,
            ],
            'currencies' => $currencies,
            'rows' => $rows->take(500)->map(fn ($row): array => [
                'id' => (int) $row->id,
                'number' => $row->number,
                'party' => $row->company_name ?: $row->name,
                'status' => $row->status,
                'issue_date' => $row->issue_date,
                'expected_on' => $row->expected_on,
                'currency' => $row->currency,
                'line_count' => (int) $row->line_count,
                'awaiting_lines' => (int) $row->awaiting_lines,
                'uninvoiced_lines' => (int) $row->uninvoiced_lines,
                'ordered_value' => round((float) $row->ordered_value, 4),
                'awaiting_value' => round((float) $row->awaiting_value, 4),
                'uninvoiced_value' => round((float) $row->uninvoiced_value, 4),
                'overdue' => (int) $row->awaiting_lines > 0 && $row->expected_on !== null && $row->expected_on < $today,
            ])->values(),
            'truncated' => $rows->count() > 500,
        ];
    }
}
