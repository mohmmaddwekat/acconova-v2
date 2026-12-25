<?php

namespace App\Http\Requests\Billing;

use Illuminate\Validation\Rule;

class CheckoutRequest extends ManageBillingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', Rule::in(array_keys((array) config('billing.plans', [])))],
            'interval' => ['required', Rule::in(['month', 'year'])],
        ];
    }
}
