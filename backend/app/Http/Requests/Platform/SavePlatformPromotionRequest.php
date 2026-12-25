<?php

namespace App\Http\Requests\Platform;

use App\Models\PlatformPromotion;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePlatformPromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('promotion');

        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{3,40}$/', Rule::unique('platform_promotions', 'code')->ignore($current instanceof PlatformPromotion ? $current->id : null)],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(PlatformPromotion::TYPES)],
            'value' => ['required', 'integer', 'min:1', 'max:999999999'],
            'currency' => ['nullable', 'required_if:type,fixed', 'string', 'size:3'],
            'plan_keys' => ['nullable', 'array'],
            'plan_keys.*' => ['string', Rule::in(array_keys((array) config('billing.plans', [])))],
            'billing_interval' => ['nullable', Rule::in(['month', 'year'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('type') === 'percent' && (int) $this->input('value') > 100) {
                $validator->errors()->add('value', 'A percentage cannot exceed 100.');
            }
        }];
    }

    /**
     * The validated data, with the currency kept only for fixed amounts and an empty plan list meaning all plans.
     *
     * @return array<string, mixed>
     */
    public function promotion(): array
    {
        $data = $this->validated();
        $data['currency'] = $data['type'] === 'fixed' ? strtoupper((string) $data['currency']) : null;
        $data['plan_keys'] = ($data['plan_keys'] ?? []) === [] ? null : array_values($data['plan_keys']);

        return $data;
    }
}
