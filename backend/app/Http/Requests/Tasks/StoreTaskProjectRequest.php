<?php

namespace App\Http\Requests\Tasks;

use Illuminate\Validation\Rule;

class StoreTaskProjectRequest extends ManageTaskProjectRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:3000'],
            'color' => ['nullable', Rule::in(['blue', 'green', 'purple', 'orange'])],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ];
    }
}
