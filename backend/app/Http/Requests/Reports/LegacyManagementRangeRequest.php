<?php

namespace App\Http\Requests\Reports;

class LegacyManagementRangeRequest extends ReportRangeRequest
{
    protected array $permissions = ['reports.view', 'finance.sales.view', 'finance.purchases.view', 'finance.cash.view', 'inventory.view', 'staff.view'];
}
