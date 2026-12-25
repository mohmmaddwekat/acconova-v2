<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for ProfileCenterController::preferences.
 */
class PreferencesProfileCenterRequest extends FormRequest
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
            'locale' => ['required', Rule::in(['ar', 'en'])],
            'timezone' => ['required', 'timezone'],
            'date_format' => ['required', Rule::in(['numeric', 'long'])],
            'hour_cycle' => ['required', Rule::in(['h12', 'h23'])],
            'week_start' => ['required', Rule::in(['sunday', 'monday', 'saturday'])],
            'density' => ['required', Rule::in(['comfortable', 'compact'])],
            'theme' => ['required', Rule::in(['light', 'dark', 'system'])],
            'reduced_motion' => ['required', 'boolean'],
            'page_size' => ['required', Rule::in([10, 25, 50])],
        ];
    }
}
