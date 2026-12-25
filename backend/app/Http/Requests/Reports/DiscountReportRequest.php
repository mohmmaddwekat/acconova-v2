<?php

namespace App\Http\Requests\Reports;

class DiscountReportRequest extends CurrencyRangeReportRequest
{
    protected array $permissions = ['reports.view', 'finance.sales.view'];
}
