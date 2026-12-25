<?php

namespace App\Http\Requests\Billing;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for submitting an offline (manual) payment request.
 */
class StoreManualPaymentRequest extends FormRequest
{
    public const METHODS = [
        'cash',
        'bank_transfer',
        'card_terminal',
        'mobile_wallet',
        'other',
    ];

    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'workspace.settings.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan_key' => ['required', 'string', Rule::in(array_keys((array) config('billing.plans', [])))],
            'billing_interval' => ['required', 'string', Rule::in(['month', 'year'])],
            'method' => ['required', 'string', Rule::in(self::METHODS)],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'promo_code' => ['nullable', 'string', 'max:40'],
        ];
    }
}
