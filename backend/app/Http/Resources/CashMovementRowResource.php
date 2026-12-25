<?php

namespace App\Http\Resources;

use App\Models\CashMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A cash movement as shown in lists.
 *
 * @mixin CashMovement
 */
class CashMovementRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $allocated = (float) (
            $this->allocated_total
            ?? $this->allocations->sum(fn ($allocation): float => (float) $allocation->amount)
        );

        return [
            'id' => $this->id,
            'number' => $this->number,
            'direction' => $this->direction,
            'status' => $this->status,
            'category' => $this->category,
            'cost_center' => $this->cost_center,
            'party' => $this->party ? [
                'id' => $this->party->id,
                'name' => $this->party->company_name ?: $this->party->name,
            ] : null,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'movement_date' => $this->movement_date->format('Y-m-d'),
            'method' => $this->method,
            'reference' => $this->reference,
            'notes' => $this->notes,
            'allocated_total' => number_format($allocated, 4, '.', ''),
            'unallocated_total' => number_format(max((float) $this->amount - $allocated, 0), 4, '.', ''),
            'applied_to' => $this->allocations->map(fn ($allocation): array => [
                'document_id' => $allocation->financial_document_id,
                'document_number' => $allocation->document?->number,
                'amount' => $allocation->amount,
            ])->values(),
            'check_number' => $this->check_number,
            'check_due_date' => $this->check_due_date?->format('Y-m-d'),
            'check_status' => $this->check_status,
        ];
    }
}
