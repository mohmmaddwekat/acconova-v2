<?php

namespace App\Http\Requests\Reports;

class SalesReportRequest extends CurrencyRangeReportRequest
{
    protected array $permissions = ['reports.view', 'finance.sales.view'];
}
