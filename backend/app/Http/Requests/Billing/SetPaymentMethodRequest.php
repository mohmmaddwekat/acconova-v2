<?php

namespace App\Http\Requests\Billing;

use Illuminate\Validation\Rule;

class SetPaymentMethodRequest extends ManageBillingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['method' => ['required', Rule::in(['card', 'manual'])]];
    }
}
