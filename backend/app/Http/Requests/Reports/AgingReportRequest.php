<?php

namespace App\Http\Requests\Reports;

class AgingReportRequest extends ReportRequest
{
    protected array $permissions = ['reports.view', 'finance.sales.view', 'finance.purchases.view', 'finance.cash.view'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['side' => ['nullable', 'in:customer,supplier']];
    }

    public function side(): string
    {
        return $this->validated('side') ?? 'customer';
    }
}
