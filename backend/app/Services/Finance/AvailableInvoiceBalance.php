<?php

namespace App\Services\Finance;

use App\Models\CashAllocation;
use App\Models\CashMovement;

class AvailableInvoiceBalance
{
    /**
     * Balance a draft can still allocate to the invoice. A correction draft
     * replaces its posted source, whose allocation is reversed on posting, so
     * that amount counts as available again.
     */
    public function for(CashMovement $movement, CashAllocation $allocation): ?string
    {
        $balance = $allocation->document?->balance_due;

        if ($balance === null || $movement->status !== 'draft' || ! $movement->corrected_from_id) {
            return $balance;
        }

        $released = (float) CashAllocation::query()
            ->where('cash_movement_id', $movement->corrected_from_id)
            ->where('financial_document_id', $allocation->financial_document_id)
            ->sum('amount');

        return number_format((float) $balance + $released, 4, '.', '');
    }
}
