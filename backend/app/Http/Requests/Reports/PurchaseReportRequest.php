<?php

namespace App\Http\Requests\Reports;

class PurchaseReportRequest extends CurrencyRangeReportRequest
{
    protected array $permissions = ['reports.view', 'finance.purchases.view'];
}
