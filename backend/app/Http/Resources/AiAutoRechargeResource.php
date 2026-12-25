<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiAutoRechargeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'enabled' => (bool) $this->auto_recharge_enabled,
            'threshold_tokens' => (int) $this->auto_recharge_threshold_tokens,
            'recharge_tokens' => (int) $this->auto_recharge_tokens,
            'recharge_amount_minor' => (int) $this->auto_recharge_amount_minor,
            'currency' => strtoupper((string) $this->auto_recharge_currency),
        ];
    }
}
