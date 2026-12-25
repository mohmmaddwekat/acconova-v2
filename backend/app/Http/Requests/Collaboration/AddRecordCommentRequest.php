<?php

namespace App\Http\Requests\Collaboration;

class AddRecordCommentRequest extends RecordCollaborationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }
}
