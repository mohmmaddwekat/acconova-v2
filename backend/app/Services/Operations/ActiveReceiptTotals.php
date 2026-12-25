<?php

namespace App\Services\Operations;

use Illuminate\Support\Facades\DB;

/**
 * Sums the non-voided receipts applied to an invoice or received from a party.
 */
class ActiveReceiptTotals
{
    public function forInvoice(
        int $organizationId,
        int $documentId,
    ): float {
        return (float) DB::table(
            'cash_allocations as allocation',
        )
            ->join(
                'cash_movements as movement',
                'movement.id',
                '=',
                'allocation.cash_movement_id',
            )
            ->where(
                'movement.organization_id',
                $organizationId,
            )
            ->where(
                'allocation.financial_document_id',
                $documentId,
            )
            ->where('movement.status', 'posted')
            ->where('movement.direction', 'incoming')
            ->where(
                'movement.category',
                'customer_receipt',
            )
            ->whereNull('movement.reversal_of_id')
            ->where(function ($query): void {
                $query
                    ->where('movement.method', '!=', 'check')
                    ->orWhereNull('movement.check_status')
                    ->orWhereNotIn(
                        'movement.check_status',
                        ['bounced', 'cancelled'],
                    );
            })
            ->sum('allocation.amount');
    }

    public function forParty(
        int $organizationId,
        int $partyId,
        string $currency,
    ): float {
        return (float) DB::table('cash_movements')
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where('party_id', $partyId)
            ->where('currency', $currency)
            ->where('status', 'posted')
            ->where('direction', 'incoming')
            ->where('category', 'customer_receipt')
            ->whereNull('reversal_of_id')
            ->where(function ($query): void {
                $query
                    ->where('method', '!=', 'check')
                    ->orWhereNull('check_status')
                    ->orWhereNotIn(
                        'check_status',
                        ['bounced', 'cancelled'],
                    );
            })
            ->sum('amount');
    }
}
