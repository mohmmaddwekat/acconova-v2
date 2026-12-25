<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for PlatformTeamController::storeAdjustment.
 */
class StoreAdjustmentPlatformTeamRequest extends FormRequest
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
            'platform_staff_id' => ['required', 'integer', 'exists:platform_staff,id'],
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'label' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'between:-1000000,1000000', 'not_in:0'],
        ];
    }
}
