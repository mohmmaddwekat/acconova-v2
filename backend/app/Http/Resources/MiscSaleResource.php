<?php

namespace App\Http\Resources;

use App\Models\FinancialDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A walk-in sale invoice as returned after saving.
 *
 * @mixin FinancialDocument
 */
class MiscSaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'total' => $this->total,
            'discount_total' => $this->discount_total,
            'issue_date' => $this->issue_date->format('Y-m-d'),
            'status' => $this->status,
        ];
    }
}
