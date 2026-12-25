<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Validation\Rule;

class ConversationLibraryRequest extends ConversationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['media', 'files', 'links'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
