<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for ProfileCenterController::upload.
 */
class UploadProfileCenterRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,webp,zip,txt,csv', 'max:51200'],
            'category' => ['required', Rule::in(['personal', 'work', 'policies', 'certificates', 'financial', 'other'])],
        ];
    }
}
