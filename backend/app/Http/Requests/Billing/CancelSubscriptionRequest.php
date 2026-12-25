<?php

namespace App\Http\Requests\Billing;

use Illuminate\Validation\Rule;

class CancelSubscriptionRequest extends ManageBillingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::in(['too_expensive', 'not_using', 'missing_feature', 'temporary', 'other'])],
            'feedback' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
