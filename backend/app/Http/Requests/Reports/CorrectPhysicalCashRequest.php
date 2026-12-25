<?php

namespace App\Http\Requests\Reports;

class CorrectPhysicalCashRequest extends ReportRequest
{
    protected array $financePermissions = ['finance.cash.correct'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'destination' => ['required', 'in:cash,noncash,unclassified'],
            'settled_on' => ['required_unless:destination,unclassified', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'confirmed' => ['required', 'accepted'],
        ];
    }
}
