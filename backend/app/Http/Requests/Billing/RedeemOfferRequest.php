<?php

namespace App\Http\Requests\Billing;

class RedeemOfferRequest extends ManageBillingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:80']];
    }
}
