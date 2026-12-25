<?php

namespace App\Http\Requests\Platform;

use App\Models\MarketplacePlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for PlatformMarketplaceController::update.
 */
class UpdatePlatformMarketplaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'description_en' => ['nullable', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:255'],
            'systems' => ['required', 'array', 'min:1'],
            'systems.*' => ['string', Rule::in(config('marketplace.systems'))],
            'currency' => ['required', Rule::in(config('marketplace.currencies'))],
            'license_scope' => ['required', Rule::in(['workspace', 'user'])],
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'access' => ['sometimes', Rule::in(['everyone', 'selected', 'plans'])],
            'allowed_account_plans' => ['sometimes', 'array'],
            'allowed_account_plans.*' => ['string', Rule::in(array_keys((array) config('billing.plans')))],
            'enabled_placements' => ['sometimes', 'array'],
            'enabled_placements.*.slot' => ['required', Rule::in(array_keys((array) config('marketplace.placements')))],
            'enabled_placements.*.position' => ['required', Rule::in((array) config('marketplace.positions'))],
            'organization_ids' => ['array', 'max:500'],
            'organization_ids.*' => ['integer', 'exists:organizations,id'],
            'plans' => ['required', 'array', 'min:1', 'max:8'],
            'plans.*.key' => ['required', 'string', 'regex:/^[a-z0-9_]{2,40}$/', 'distinct'],
            'plans.*.name_en' => ['required', 'string', 'max:80'],
            'plans.*.name_ar' => ['nullable', 'string', 'max:80'],
            'plans.*.billing_type' => ['required', Rule::in(MarketplacePlan::BILLING_TYPES)],
            'plans.*.monthly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'plans.*.yearly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'plans.*.once' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'plans.*.trial_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'plans.*.feature_keys' => ['array'],
            'plans.*.feature_keys.*' => ['string'],
        ];
    }
}
