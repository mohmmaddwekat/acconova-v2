<?php

namespace App\Http\Resources;

use App\Models\GovernmentObligation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GovernmentObligation
 */
class GovernmentObligationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tax_rule_id' => $this->tax_rule_id,
            'authority_name' => $this->authority_name,
            'title' => $this->title,
            'obligation_type' => $this->obligation_type,
            'country_code' => $this->country_code,
            'region_code' => $this->region_code,
            'period_start' => $this->period_start?->format('Y-m-d'),
            'period_end' => $this->period_end?->format('Y-m-d'),
            'due_date' => $this->due_date->format('Y-m-d'),
            'amount' => $this->amount,
            'paid_total' => $this->paid_total,
            'balance_due' => $this->balance_due,
            'currency' => $this->currency,
            'status' => $this->status,
            'notes' => $this->notes,
        ];
    }
}
