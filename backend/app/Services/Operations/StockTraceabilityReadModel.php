<?php

namespace App\Services\Operations;

use Illuminate\Support\Facades\DB;

/**
 * Stock traceability screens: backorders, returns, warranties, serial numbers and batches.
 */
class StockTraceabilityReadModel
{
    public function backorders(int $organizationId): array
    {
        return DB::table('trade_document_lines as line')
            ->join(
                'trade_documents as document',
                'document.id',
                '=',
                'line.trade_document_id',
            )
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'document.party_id',
            )
            ->leftJoin(
                'products as product',
                'product.id',
                '=',
                'line.product_id',
            )
            ->where('document.organization_id', $organizationId)
            ->where('line.organization_id', $organizationId)
            ->where('document.kind', 'sales_order')
            ->whereNotIn(
                'document.status',
                ['cancelled', 'converted', 'invoiced'],
            )
            ->whereRaw(
                'line.quantity > line.fulfilled_quantity',
            )
            ->orderBy('document.expected_on')
            ->get([
                'document.id as order_id',
                'document.number',
                'document.expected_on',
                'document.currency',
                'line.id as line_id',
                'line.product_id',
                'line.description',
                'line.quantity',
                'line.fulfilled_quantity',
                'party.name',
                'party.company_name',
                'product.name as product_name',
            ])
            ->map(fn ($row): array => [
                'order_id' => $row->order_id,
                'number' => $row->number,
                'party' => $row->company_name ?: $row->name,
                'product' => $row->product_name ?: $row->description,
                'ordered' => (string) $row->quantity,
                'fulfilled' => number_format(
                    (float) $row->fulfilled_quantity,
                    4,
                    '.',
                    '',
                ),
                'backorder' => number_format(
                    max(
                        (float) $row->quantity
                        - (float) $row->fulfilled_quantity,
                        0,
                    ),
                    4,
                    '.',
                    '',
                ),
                'expected_on' => $row->expected_on,
                'currency' => $row->currency,
            ])
            ->all();
    }

    public function returns(int $organizationId): array
    {
        return DB::table('return_requests as request')
            ->leftJoin(
                'financial_documents as document',
                'document.id',
                '=',
                'request.financial_document_id',
            )
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'request.party_id',
            )
            ->where('request.organization_id', $organizationId)
            ->orderByDesc('request.id')
            ->get([
                'request.id',
                'request.kind',
                'request.status',
                'request.reason',
                'request.total_quantity',
                'request.notes',
                'request.created_at',
                'document.number as document_number',
                'party.name',
                'party.company_name',
            ])
            ->map(fn ($row): array => [
                ...((array) $row),
                'party' => $row->company_name ?: $row->name,
            ])
            ->all();
    }

    public function warranties(int $organizationId): array
    {
        DB::table('warranty_records')
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->whereDate(
                'ends_on',
                '<',
                now()->toDateString(),
            )
            ->update([
                'status' => 'expired',
                'updated_at' => now(),
            ]);

        $claimStats = DB::table('warranty_claims')
            ->where('organization_id', $organizationId)
            ->selectRaw(
                "warranty_record_id,
                 COUNT(*) as claim_count,
                 SUM(CASE WHEN status IN ('open', 'in_progress') THEN 1 ELSE 0 END) as open_claim_count,
                 MAX(id) as last_claim_id",
            )
            ->groupBy('warranty_record_id');

        $claims = DB::table('warranty_claims')
            ->where('organization_id', $organizationId)
            ->orderByDesc('claimed_on')
            ->orderByDesc('id')
            ->get()
            ->groupBy('warranty_record_id');

        return DB::table('warranty_records as warranty')
            ->leftJoin(
                'products as product',
                'product.id',
                '=',
                'warranty.product_id',
            )
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'warranty.party_id',
            )
            ->leftJoin(
                'financial_documents as document',
                'document.id',
                '=',
                'warranty.financial_document_id',
            )
            ->leftJoinSub(
                $claimStats,
                'claim_stats',
                'claim_stats.warranty_record_id',
                '=',
                'warranty.id',
            )
            ->leftJoin(
                'warranty_claims as last_claim',
                'last_claim.id',
                '=',
                'claim_stats.last_claim_id',
            )
            ->where('warranty.organization_id', $organizationId)
            ->orderBy('warranty.ends_on')
            ->get([
                'warranty.id',
                'warranty.party_id',
                'warranty.product_id',
                'warranty.financial_document_id',
                'warranty.serial_number',
                'warranty.starts_on',
                'warranty.ends_on',
                'warranty.status',
                'warranty.notes',
                'product.name as product',
                'party.name',
                'party.company_name',
                'document.number as document_number',
                DB::raw('COALESCE(claim_stats.claim_count, 0) as claim_count'),
                DB::raw('COALESCE(claim_stats.open_claim_count, 0) as open_claim_count'),
                'last_claim.status as last_claim_status',
                'last_claim.reason as last_claim_reason',
                'last_claim.resolution as last_claim_resolution',
            ])
            ->map(function ($row) use ($claims): array {
                $history = $claims
                    ->get($row->id, collect())
                    ->take(12)
                    ->map(fn ($claim): array => [
                        'id' => $claim->id,
                        'claimed_on' => $claim->claimed_on,
                        'status' => $claim->status,
                        'reason' => $claim->reason,
                        'resolution' => $claim->resolution,
                    ])
                    ->values()
                    ->all();

                return [
                    ...((array) $row),
                    'party' => $row->company_name
                        ?: $row->name,
                    'expired' => $row->ends_on
                        < now()->toDateString(),
                    'claims' => $history,
                ];
            })
            ->all();
    }

    public function serials(int $organizationId): array
    {
        return DB::table('inventory_serials as serial')
            ->leftJoin(
                'products as product',
                'product.id',
                '=',
                'serial.product_id',
            )
            ->leftJoin(
                'warehouses as warehouse',
                'warehouse.id',
                '=',
                'serial.warehouse_id',
            )
            ->leftJoin(
                'parties as customer',
                'customer.id',
                '=',
                'serial.customer_party_id',
            )
            ->where('serial.organization_id', $organizationId)
            ->orderByDesc('serial.id')
            ->get([
                'serial.id',
                'serial.product_id',
                'serial.serial_number',
                'serial.status',
                'serial.received_on',
                'serial.sold_on',
                'serial.customer_party_id',
                'serial.notes',
                'product.name as product',
                'warehouse.name as warehouse',
                'customer.name as customer_name',
                'customer.company_name as customer_company',
            ])
            ->map(fn ($row): array => [
                ...((array) $row),
                'customer' => $row->customer_company
                    ?: $row->customer_name,
            ])
            ->all();
    }

    public function batches(int $organizationId): array
    {
        DB::table('inventory_batches')
            ->where('organization_id', $organizationId)
            ->whereIn(
                'status',
                ['available', 'quarantine'],
            )
            ->whereNotNull('expiry_date')
            ->whereDate(
                'expiry_date',
                '<',
                now()->toDateString(),
            )
            ->update([
                'status' => 'expired',
                'updated_at' => now(),
            ]);

        return DB::table('inventory_batches as batch')
            ->leftJoin(
                'products as product',
                'product.id',
                '=',
                'batch.product_id',
            )
            ->leftJoin(
                'warehouses as warehouse',
                'warehouse.id',
                '=',
                'batch.warehouse_id',
            )
            ->where('batch.organization_id', $organizationId)
            ->orderBy('batch.expiry_date')
            ->orderByDesc('batch.id')
            ->get([
                'batch.id',
                'batch.product_id',
                'batch.lot_code',
                'batch.quantity',
                'batch.manufactured_on',
                'batch.expiry_date',
                'batch.status',
                'batch.notes',
                'product.name as product',
                'warehouse.name as warehouse',
            ])
            ->map(fn ($row): array => [
                ...((array) $row),
                'quantity' => number_format(
                    (float) $row->quantity,
                    4,
                    '.',
                    '',
                ),
                'expired' => $row->expiry_date !== null
                    && $row->expiry_date < now()->toDateString(),
            ])
            ->all();
    }
}
