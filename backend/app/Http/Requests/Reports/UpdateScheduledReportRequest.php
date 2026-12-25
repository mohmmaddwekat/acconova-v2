<?php

namespace App\Http\Requests\Reports;

class UpdateScheduledReportRequest extends RunScheduledReportRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'active' => ['nullable', 'boolean'],
            'run_hour' => ['nullable', 'integer', 'between:0,23'],
            'day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'integer', 'between:1,28'],
        ];
    }
}
