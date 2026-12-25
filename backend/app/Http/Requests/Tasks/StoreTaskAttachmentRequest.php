<?php

namespace App\Http\Requests\Tasks;

class StoreTaskAttachmentRequest extends TaskItemRequest
{
    protected bool $mustBeEditable = true;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:20480']];
    }
}
