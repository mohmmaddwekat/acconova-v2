<?php

namespace App\Http\Requests\Reports;

class LedgerPageRequest extends ReportRequest
{
    protected array $permissions = ['reports.view', 'reports.ledger_activity.view'];
}
