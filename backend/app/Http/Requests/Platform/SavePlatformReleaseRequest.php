<?php

namespace App\Http\Requests\Platform;

use App\Models\PlatformRelease;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePlatformReleaseRequest extends FormRequest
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
            'title_ar' => ['required', 'string', 'max:140'],
            'title_en' => ['required', 'string', 'max:140'],
            'body_ar' => ['nullable', 'string', 'max:1000'],
            'body_en' => ['nullable', 'string', 'max:1000'],
            'link_url' => ['nullable', 'string', 'max:255', 'regex:/^\/[^\s]*$/'],
            'feature_path' => ['nullable', 'string', 'max:120', 'regex:/^\/[^\s]*$/'],
            'status' => ['required', Rule::in(PlatformRelease::STATUSES)],
            'delivery' => ['required', Rule::in(PlatformRelease::DELIVERIES)],
            'audience_type' => ['required', Rule::in(['all', 'plans'])],
            'plan_keys' => ['nullable', 'array', 'required_if:audience_type,plans'],
            'plan_keys.*' => ['string', Rule::in(array_keys((array) config('billing.plans', [])))],
            'release_at' => ['nullable', 'date'],
            'new_days' => ['required', 'integer', 'min:1', 'max:365'],
            'banner_days' => ['required', 'integer', 'min:1', 'max:90'],
        ];
    }

    /**
     * The validated data; plan keys apply only when the audience is "plans".
     *
     * @return array<string, mixed>
     */
    public function release(): array
    {
        $data = $this->validated();
        $data['plan_keys'] = $data['audience_type'] === 'plans' ? array_values($data['plan_keys'] ?? []) : null;

        return $data;
    }
}
