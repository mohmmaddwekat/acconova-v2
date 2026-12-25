<?php

namespace App\Http\Requests\Platform;

use Illuminate\Validation\Rule;

class RecordManualPaymentRequest extends PlatformAdminRequest
{
    public const METHODS = ['cash', 'bank_transfer', 'card_terminal', 'mobile_wallet', 'other'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'plan_key' => ['required', 'string', Rule::in(array_keys((array) config('billing.plans', [])))],
            'billing_interval' => ['required', 'string', Rule::in(['month', 'year'])],
            'period_count' => ['required', 'integer', 'min:1', 'max:36'],
            'method' => ['required', 'string', Rule::in(self::METHODS)],
            'amount_minor' => ['nullable', 'integer', 'min:1', 'max:999999999999'],
            'reference' => ['nullable', 'string', 'max:120'],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'current_password' => ['required', 'current_password'],
        ];
    }
}
