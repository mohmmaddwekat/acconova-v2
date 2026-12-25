<?php

namespace App\Http\Resources;

use App\Models\CashMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A cheque payment or receipt in the cheque register.
 *
 * @mixin CashMovement
 */
class ReturnedChequeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'direction' => $this->direction,
            'party_name' => $this->party?->company_name ?: $this->party?->name,
            'branch' => $this->branch_label,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'movement_date' => $this->movement_date->toDateString(),
            'check_number' => $this->check_number,
            'check_bank' => $this->check_bank,
            'check_due_date' => $this->check_due_date?->toDateString(),
            'check_status' => $this->check_status,
            'returned_on' => $this->check_returned_on?->toDateString(),
            'return_reason' => $this->check_return_reason,
            'endorsed_movement_id' => $this->method_details['endorsed_movement_id'] ?? null,
        ];
    }
}
