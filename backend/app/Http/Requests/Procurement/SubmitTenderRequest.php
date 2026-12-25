<?php

namespace App\Http\Requests\Procurement;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for TenderController::submit.
 */
class SubmitTenderRequest extends FormRequest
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
        return ['attachment' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:2048']];
    }
}
