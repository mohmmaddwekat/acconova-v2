<?php

namespace App\Http\Requests\Collaboration;

class AddRecordTagRequest extends ManageRecordCollaborationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:20'],
        ];
    }
}
