<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for PlatformSettingsController::teamDefaults.
 */
class TeamDefaultsPlatformSettingsRequest extends FormRequest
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
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'commission_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'currency' => ['required', 'string', 'size:3'],
        ];
    }
}
