<?php

namespace App\Http\Resources;

use App\Models\CashMovement;
use App\Services\Finance\AvailableInvoiceBalance;
use Illuminate\Http\Request;

/**
 * A cash movement with its allocations, cheque and government details.
 *
 * @mixin CashMovement
 */
class CashMovementDetailResource extends CashMovementRowResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $balances = app(AvailableInvoiceBalance::class);

        return [
            ...parent::toArray($request),
            'party_id' => $this->party_id,
            'government_obligation_id' => $this->government_obligation_id,
            'department_id' => $this->department_id,
            'corrected_from_id' => $this->corrected_from_id,
            'reversal_of_id' => $this->reversal_of_id,
            'account_label' => $this->account_label,
            'branch_label' => $this->branch_label,
            'cost_center' => $this->cost_center,
            'check_bank' => $this->check_bank,
            'method_details' => $this->method_details,
            'notes' => $this->notes,
            'correction_reason' => $this->correction_reason,
            'posted_at' => $this->posted_at?->toIso8601String(),
            'allocations' => $this->allocations->map(fn ($allocation) => [
                'id' => $allocation->id,
                'financial_document_id' => $allocation->financial_document_id,
                'document_number' => $allocation->document?->number,
                'document_total' => $allocation->document?->total,
                'document_balance_due' => $balances->for($this->resource, $allocation),
                'amount' => $allocation->amount,
            ])->values(),
            'government_obligation' => $this->governmentObligation ? [
                'id' => $this->governmentObligation->id,
                'title' => $this->governmentObligation->title,
                'authority_name' => $this->governmentObligation->authority_name,
                'balance_due' => $this->governmentObligation->balance_due,
            ] : null,
        ];
    }
}
