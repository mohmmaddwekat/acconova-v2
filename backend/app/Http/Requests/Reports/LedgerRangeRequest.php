<?php

namespace App\Http\Requests\Reports;

use App\Tenancy\TenantContext;

/**
 * General-ledger reports: reports.view plus ledger activity, over a date range and a currency.
 */
class LedgerRangeRequest extends ReportRangeRequest
{
    protected array $permissions = ['reports.view', 'reports.ledger_activity.view'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/']];
    }

    public function currency(): string
    {
        $currency = $this->validated('currency');

        return $currency ? strtoupper($currency) : strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }
}
