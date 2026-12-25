<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An imported bank statement line with the cash movement that looks like its match.
 */
class BankStatementLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $movement = $this->resource->suggested_movement;
        $line = (array) $this->resource;
        unset($line['suggested_movement']);

        return [
            ...$line,
            'suggested_match' => $movement ? [
                'id' => $movement->id,
                'number' => $movement->number,
                'direction' => $movement->direction,
                'movement_date' => $movement->movement_date?->format('Y-m-d'),
                'amount' => $movement->amount,
                'reference' => $movement->reference,
                'method' => $movement->method,
            ] : null,
        ];
    }
}
