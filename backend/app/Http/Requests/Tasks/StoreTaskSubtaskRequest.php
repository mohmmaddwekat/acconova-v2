<?php

namespace App\Http\Requests\Tasks;

class StoreTaskSubtaskRequest extends EditTaskRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:220']];
    }
}
