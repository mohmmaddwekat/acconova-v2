<?php

namespace App\Http\Requests\Reports;

class LedgerActivityPageRequest extends ReportRequest
{
    protected array $permissions = ['reports.view', 'reports.ledger_activity.view', 'finance.cash.view', 'finance.sales.view', 'finance.purchases.view'];
}
