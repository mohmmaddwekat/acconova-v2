<?php

namespace App\Http\Requests\Billing;

use Illuminate\Validation\Rule;

class PurchaseAddonRequest extends ManageBillingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'addon' => ['required', 'string', Rule::in(array_keys((array) config('billing_growth.addons', [])))],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'target_quantity' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ];
    }
}
