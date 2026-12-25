<?php

namespace App\Http\Resources;

use App\Models\BillingManualPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BillingManualPayment
 */
class ManualPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'method' => (string) $this->method,
            'status' => (string) $this->status,
            'plan_key' => (string) $this->plan_key,
            'billing_interval' => (string) $this->billing_interval,
            'amount_minor' => (int) $this->amount_minor,
            'currency' => (string) $this->currency,
            'reference' => $this->reference,
            'notes' => $this->notes,
            'requested_at' => $this->requested_at?->toIso8601String(),
        ];
    }
}
