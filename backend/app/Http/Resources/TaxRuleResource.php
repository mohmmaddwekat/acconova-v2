<?php

namespace App\Http\Resources;

use App\Models\TaxRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaxRule
 */
class TaxRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'tax_type' => $this->tax_type,
            'country_code' => $this->country_code,
            'region_code' => $this->region_code,
            'applies_to' => $this->applies_to,
            'rate' => $this->rate,
            'inclusive' => (bool) $this->inclusive,
            'recoverable' => (bool) $this->recoverable,
            'effective_from' => $this->effective_from?->format('Y-m-d'),
            'effective_to' => $this->effective_to?->format('Y-m-d'),
            'active' => (bool) $this->active,
            'notes' => $this->notes,
        ];
    }
}
