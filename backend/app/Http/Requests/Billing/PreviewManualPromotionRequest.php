<?php

namespace App\Http\Requests\Billing;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for previewing a promo code on a manual payment.
 */
class PreviewManualPromotionRequest extends FormRequest
{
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
            'promo_code' => ['required', 'string', 'max:40'],
        ];
    }
}
