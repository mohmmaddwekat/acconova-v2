<?php

namespace App\Http\Requests\Reports;

class StudioBoardRequest extends StudioRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:160'], 'layout' => ['required', 'array', 'min:4', 'max:8'], 'shared' => ['nullable', 'boolean']];
    }
}
