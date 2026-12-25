<?php

namespace App\Http\Requests\Reports;

class ProcurementReportPageRequest extends ReportRequest
{
    protected array $permissions = ['reports.view', 'finance.tenders.view'];
}
