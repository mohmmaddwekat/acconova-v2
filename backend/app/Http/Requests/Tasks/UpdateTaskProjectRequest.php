<?php

namespace App\Http\Requests\Tasks;

use Illuminate\Validation\Rule;

class UpdateTaskProjectRequest extends ManageTaskProjectRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'color' => ['sometimes', 'nullable', Rule::in(['blue', 'green', 'purple', 'orange'])],
            'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ];
    }
}
