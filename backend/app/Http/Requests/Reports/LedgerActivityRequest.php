<?php

namespace App\Http\Requests\Reports;

use App\Services\Reports\LedgerActivityReportService;
use Illuminate\Validation\Rule;

class LedgerActivityRequest extends ReportRangeRequest
{
    protected array $permissions = ['reports.view', 'reports.ledger_activity.view', 'finance.cash.view', 'finance.sales.view', 'finance.purchases.view'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'account' => ['nullable', Rule::in(app(LedgerActivityReportService::class)->accounts())]];
    }
}
