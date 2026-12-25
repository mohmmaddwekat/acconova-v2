<?php

namespace App\Http\Requests\Reports;

use Illuminate\Validation\Rule;

class SaveStudioVisualizationRequest extends StudioRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'report_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(['table', 'bar', 'line', 'area', 'pie', 'donut'])],
            'x' => ['nullable', 'string', 'max:100'],
            'y' => ['nullable', 'string', 'max:100'],
        ];
    }
}
