<?php

namespace App\Http\Requests\Reports;

class CashBoxAuditRequest extends ReportRangeRequest
{
    protected array $financePermissions = ['finance.cash.view'];
}
