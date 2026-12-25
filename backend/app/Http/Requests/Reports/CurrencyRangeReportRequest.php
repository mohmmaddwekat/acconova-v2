<?php

namespace App\Http\Requests\Reports;

/**
 * A ranged report that can be limited to one currency.
 */
class CurrencyRangeReportRequest extends ReportRangeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'currency' => ['nullable', 'regex:/^[A-Z]{3}$/']];
    }

    public function currency(): ?string
    {
        return $this->validated('currency');
    }
}
