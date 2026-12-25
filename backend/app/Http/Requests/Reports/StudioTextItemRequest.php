<?php

namespace App\Http\Requests\Reports;

class StudioTextItemRequest extends StudioRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'report_id' => ['nullable', 'integer'],
            'anchor_key' => ['nullable', 'string', 'max:180'],
            'period_date' => ['nullable', 'date'],
            'body' => ['required', 'string', 'max:4000'],
            'mentions' => ['nullable', 'array', 'max:20'],
            'mentions.*' => ['integer'],
        ];
    }
}
