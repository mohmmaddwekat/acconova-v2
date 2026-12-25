<?php

namespace App\Http\Requests\Reports;

class ProfitabilityRequest extends LegacyManagementRangeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'dimension' => ['nullable', 'in:product,customer']];
    }

    public function dimension(): string
    {
        return $this->validated('dimension') ?? 'product';
    }
}
