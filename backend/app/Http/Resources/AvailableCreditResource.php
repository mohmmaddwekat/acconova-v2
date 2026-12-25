<?php

namespace App\Http\Resources;

use App\Models\CashMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A posted receipt / payment with money still unallocated.
 *
 * @mixin CashMovement
 */
class AvailableCreditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'movement_date' => $this->movement_date->format('Y-m-d'),
            'method' => $this->method,
            'amount' => $this->amount,
            'allocated' => number_format($this->getAttribute('allocated_amount'), 4, '.', ''),
            'available' => number_format($this->getAttribute('available_amount'), 4, '.', ''),
            'currency' => $this->currency,
        ];
    }
}
