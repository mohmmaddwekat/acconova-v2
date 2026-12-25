<?php

namespace App\Http\Requests\Reports;

class CashBoxReportRequest extends ReportRangeRequest
{
    protected array $financePermissions = ['finance.cash.view'];
}
