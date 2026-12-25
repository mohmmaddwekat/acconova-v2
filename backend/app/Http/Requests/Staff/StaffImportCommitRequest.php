<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A chunked staff import commit. One-shot submissions (no cursor) stay accepted for older API clients.
 */
class StaffImportCommitRequest extends FormRequest
{
    public const MAX_CHUNK_SIZE = 1000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->input('type') === 'payroll' || ! $this->has('cursor')) {
            return [];
        }

        return [
            'cursor' => ['required', 'integer', 'min:0'],
            'chunk_size' => ['nullable', 'integer', 'min:100', 'max:'.self::MAX_CHUNK_SIZE],
        ];
    }
}
