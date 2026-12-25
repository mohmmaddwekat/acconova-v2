<?php

namespace App\Services\Operations;

use Illuminate\Support\Facades\DB;

/**
 * Sales pipeline and trade documents (quotations, proformas, sales and purchase orders).
 */
class SalesPipelineReadModel
{
    public function pipeline(int $organizationId): array
    {
        $stageOrder = [
            'prospect' => 1,
            'contacted' => 2,
            'quoted' => 3,
            'negotiating' => 4,
            'won' => 5,
            'lost' => 6,
        ];

        return DB::table('sales_opportunities as opportunity')
            ->leftJoin(
                'parties as party',
                function ($join): void {
                    $join->on('party.id', '=', 'opportunity.party_id')->on('party.organization_id', '=', 'opportunity.organization_id');
                },
            )
            ->where('opportunity.organization_id', $organizationId)
            ->orderBy('opportunity.next_action_on')
            ->orderByDesc('opportunity.id')
            ->get([
                'opportunity.id',
                'opportunity.party_id',
                'opportunity.title',
                'opportunity.stage',
                'opportunity.expected_value',
                'opportunity.probability',
                'opportunity.expected_close_on',
                'opportunity.next_action_on',
                'opportunity.notes',
                'opportunity.lost_reason',
                'opportunity.currency',
                'opportunity.request_kind',
                'opportunity.external_reference',
                'opportunity.received_on',
                'opportunity.response_due_on',
                'opportunity.submitted_on',
                'opportunity.outcome_on',
                'party.name',
                'party.company_name',
            ])
            ->map(fn ($row): array => [
                ...((array) $row),
                'party' => $row->company_name ?: $row->name,
                'response_status' => $row->request_kind === null ? null : match (true) {
                    $row->submitted_on !== null => $row->submitted_on > $row->response_due_on ? 'submitted_late' : 'submitted_on_time',
                    in_array($row->stage, ['won', 'lost'], true) => 'closed_without_response',
                    $row->response_due_on < today()->toDateString() => 'response_overdue',
                    default => 'awaiting_response',
                },
            ])
            ->sort(function (array $left, array $right) use ($stageOrder): int {
                return [
                    $stageOrder[$left['stage']] ?? 99,
                    $left['next_action_on'] ?? '9999-12-31',
                    -((int) $left['id']),
                ] <=> [
                    $stageOrder[$right['stage']] ?? 99,
                    $right['next_action_on'] ?? '9999-12-31',
                    -((int) $right['id']),
                ];
            })
            ->values()
            ->all();
    }

    public function tradeDocuments(
        int $organizationId,
        string $kind,
    ): array {
        $conversionTotals = DB::table(
            'trade_document_conversions',
        )
            ->where('organization_id', $organizationId)
            ->selectRaw(
                'trade_document_id,
                 COUNT(*) as invoice_count',
            )
            ->groupBy('trade_document_id');

        $conversionsByDocument = DB::table(
            'trade_document_conversions as conversion',
        )
            ->join(
                'financial_documents as invoice',
                'invoice.id',
                '=',
                'conversion.financial_document_id',
            )
            ->where(
                'conversion.organization_id',
                $organizationId,
            )
            ->orderByDesc('conversion.id')
            ->get([
                'conversion.trade_document_id',
                'conversion.converted_quantity',
                'conversion.created_at',
                'invoice.id',
                'invoice.number',
                'invoice.kind',
                'invoice.status',
                'invoice.total',
                'invoice.currency',
            ])
            ->groupBy('trade_document_id');

        $lineTotals = DB::table('trade_document_lines')
            ->selectRaw(
                'trade_document_id,
                 SUM(quantity) as quantity,
                 SUM(fulfilled_quantity) as fulfilled_quantity,
                 SUM(invoiced_quantity) as invoiced_quantity,
                 MIN(id) as first_line_id',
            )
            ->where('organization_id', $organizationId)
            ->groupBy('trade_document_id');

        $receiptEvents = $kind === 'purchase_order' ? DB::table('purchase_receipt_events')
            ->where('organization_id', $organizationId)
            ->orderByDesc('id')
            ->get(['id', 'trade_document_line_id', 'event_kind', 'quantity_delta', 'new_quantity', 'received_on', 'expected_on_snapshot', 'quality_result', 'note', 'created_at'])
            ->groupBy('trade_document_line_id') : collect();

        $linesByDocument = DB::table(
            'trade_document_lines as line',
        )
            ->leftJoin(
                'products as product',
                'product.id',
                '=',
                'line.product_id',
            )
            ->leftJoin(
                'warehouses as warehouse',
                'warehouse.id',
                '=',
                'line.warehouse_id',
            )
            ->where(
                'line.organization_id',
                $organizationId,
            )
            ->orderBy('line.id')
            ->get([
                'line.id',
                'line.trade_document_id',
                'line.product_id',
                'line.warehouse_id',
                'line.description',
                'line.quantity',
                'line.unit_price',
                'line.fulfilled_quantity',
                'line.invoiced_quantity',
                'line.affects_inventory',
                'product.name as product_name',
                'warehouse.name as warehouse_name',
            ])
            ->groupBy('trade_document_id');

        return DB::table('trade_documents as document')
            ->leftJoinSub(
                $lineTotals,
                'line_totals',
                'line_totals.trade_document_id',
                '=',
                'document.id',
            )
            ->leftJoinSub(
                $conversionTotals,
                'conversion_totals',
                'conversion_totals.trade_document_id',
                '=',
                'document.id',
            )
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'document.party_id',
            )
            ->where('document.organization_id', $organizationId)
            ->where('document.kind', $kind)
            ->orderByDesc('document.issue_date')
            ->orderByDesc('document.id')
            ->get([
                'document.id',
                'document.number',
                'document.party_id',
                'document.status',
                'document.issue_date',
                'document.valid_until',
                'document.expected_on',
                'document.currency',
                'document.total',
                'document.notes',
                'document.converted_financial_document_id',
                'party.name',
                'party.company_name',
                DB::raw('COALESCE(line_totals.quantity, 0) as quantity'),
                DB::raw('COALESCE(line_totals.fulfilled_quantity, 0) as fulfilled_quantity'),
                DB::raw('COALESCE(line_totals.invoiced_quantity, 0) as invoiced_quantity'),
                DB::raw('COALESCE(conversion_totals.invoice_count, 0) as invoice_count'),
                'line_totals.first_line_id',
            ])
            ->map(function ($row) use (
                $linesByDocument,
                $conversionsByDocument,
                $receiptEvents,
            ): array {
                $invoices = $conversionsByDocument
                    ->get($row->id, collect())
                    ->map(fn ($invoice): array => [
                        'id' => $invoice->id,
                        'number' => $invoice->number,
                        'kind' => $invoice->kind,
                        'status' => $invoice->status,
                        'total' => (string) $invoice->total,
                        'currency' => $invoice->currency,
                        'converted_quantity' => (string) $invoice->converted_quantity,
                        'created_at' => $invoice->created_at,
                        'url' => $invoice->kind === 'sale_invoice'
                                ? '/app/invoices/sales/'.$invoice->id
                                : '/app/invoices/purchases/'.$invoice->id,
                    ])
                    ->values()
                    ->all();

                $lines = $linesByDocument
                    ->get($row->id, collect())
                    ->map(fn ($line): array => [
                        'id' => $line->id,
                        'product_id' => $line->product_id,
                        'product' => $line->product_name
                            ?: $line->description,
                        'warehouse_id' => $line->warehouse_id,
                        'warehouse' => $line->warehouse_name,
                        'description' => $line->description,
                        'quantity' => (string) $line->quantity,
                        'unit_price' => (string) $line->unit_price,
                        'fulfilled_quantity' => number_format(
                            (float) $line->fulfilled_quantity,
                            4,
                            '.',
                            '',
                        ),
                        'invoiced_quantity' => number_format(
                            (float) $line->invoiced_quantity,
                            4,
                            '.',
                            '',
                        ),
                        'remaining_quantity' => number_format(
                            max(
                                (float) $line->quantity
                                - (float) $line->fulfilled_quantity,
                                0,
                            ),
                            4,
                            '.',
                            '',
                        ),
                        'affects_inventory' => (bool) $line->affects_inventory,
                        'receipt_events' => $receiptEvents->get($line->id, collect())->values()->all(),
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => $row->id,
                    'number' => $row->number,
                    'party_id' => $row->party_id,
                    'party' => $row->company_name
                        ?: $row->name,
                    'status' => $row->status,
                    'issue_date' => $row->issue_date,
                    'valid_until' => $row->valid_until,
                    'expected_on' => $row->expected_on,
                    'currency' => $row->currency,
                    'total' => (string) $row->total,
                    'notes' => $row->notes,
                    'converted_financial_document_id' => $row->converted_financial_document_id,
                    'quantity' => (string) $row->quantity,
                    'fulfilled_quantity' => number_format(
                        (float) $row->fulfilled_quantity,
                        4,
                        '.',
                        '',
                    ),
                    'invoiced_quantity' => number_format(
                        (float) $row->invoiced_quantity,
                        4,
                        '.',
                        '',
                    ),
                    'invoice_count' => (int) $row->invoice_count,
                    'remaining_quantity' => number_format(
                        max(
                            (float) $row->quantity
                            - (float) $row->fulfilled_quantity,
                            0,
                        ),
                        4,
                        '.',
                        '',
                    ),
                    'first_line_id' => $row->first_line_id,
                    'lines' => $lines,
                    'invoices' => $invoices,
                ];
            })
            ->all();
    }
}
