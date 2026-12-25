<?php

namespace App\Http\Requests\Collaboration;

class CreateRecordReminderRequest extends RecordCollaborationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'due_at' => ['required', 'date', 'after:now'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
