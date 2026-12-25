<?php

namespace App\Http\Requests\Billing;

class PurchaseAiCreditsRequest extends ManageBillingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount_minor' => ['required', 'integer', 'min:100', 'max:10000000'],
            'auto_recharge' => ['required', 'boolean'],
            'threshold_tokens' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ];
    }
}
