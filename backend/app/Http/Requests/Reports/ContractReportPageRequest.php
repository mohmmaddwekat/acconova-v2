<?php

namespace App\Http\Requests\Reports;

class ContractReportPageRequest extends ReportRequest
{
    protected array $permissions = ['reports.contracts.view', 'finance.contracts.view', 'reports.view'];
}
