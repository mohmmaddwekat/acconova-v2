<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for PlatformMarketplaceController::edit.
 */
class EditPlatformMarketplaceRequest extends FormRequest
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
            'changes' => ['required', 'array', 'min:1', 'max:200'],
            'version' => ['nullable', 'string', 'max:20', 'regex:/^\d+\.\d+\.\d+$/'],
        ];
    }
}
