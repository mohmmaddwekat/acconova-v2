<?php

namespace App\Http\Requests\Billing;

class CreateReferralRequest extends ManageBillingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['email' => ['nullable', 'email:rfc', 'max:254']];
    }
}
