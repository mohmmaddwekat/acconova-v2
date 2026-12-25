<?php

namespace App\Http\Requests\Billing;

use Illuminate\Validation\Rule;

class PauseSubscriptionRequest extends ManageBillingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['days' => ['required', 'integer', Rule::in([30, 60, 90])]];
    }
}
