<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for ProfileFileController::update.
 */
class UpdateFileProfileCenterRequest extends FormRequest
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
            'favorite' => ['sometimes', 'boolean'],
            'pinned' => ['sometimes', 'boolean'],
            'category' => ['sometimes', Rule::in(['personal', 'work', 'policies', 'certificates', 'financial', 'other'])],
        ];
    }
}
