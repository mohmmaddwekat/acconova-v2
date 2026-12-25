<?php

namespace App\Http\Requests\Reports;

class CashForecastRequest extends ReportRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['weeks' => ['nullable', 'integer', 'min:1', 'max:26']];
    }

    public function weeks(): int
    {
        return (int) ($this->validated('weeks') ?? 8);
    }
}
