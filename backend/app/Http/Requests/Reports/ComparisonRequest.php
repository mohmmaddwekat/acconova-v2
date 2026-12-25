<?php

namespace App\Http\Requests\Reports;

class ComparisonRequest extends LegacyManagementRangeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'against' => ['nullable', 'in:previous,last_year']];
    }

    public function against(): string
    {
        return $this->validated('against') ?? 'previous';
    }
}
