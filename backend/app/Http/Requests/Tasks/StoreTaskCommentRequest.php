<?php

namespace App\Http\Requests\Tasks;

class StoreTaskCommentRequest extends TaskItemRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }
}
