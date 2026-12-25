<?php

namespace App\Http\Requests\Reports;

class ActualCashFlowPageRequest extends ReportRequest
{
    protected array $permissions = ['reports.actual_cash_flow.view', 'reports.view', 'finance.cash.view', 'finance.reconciliation.view'];
}
