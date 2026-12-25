<?php

namespace App\Http\Requests\Reports;

class StudioPresetRequest extends StudioRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'scope' => ['nullable', 'string', 'max:80'], 'filters' => ['required', 'array']];
    }
}
