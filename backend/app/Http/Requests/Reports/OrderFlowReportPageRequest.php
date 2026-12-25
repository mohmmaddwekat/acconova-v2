<?php

namespace App\Http\Requests\Reports;

class OrderFlowReportPageRequest extends ReportRequest
{
    public function authorize(): bool
    {
        $side = $this->route('side');
        abort_unless(in_array($side, ['sales', 'purchases'], true), 404);
        $this->permissions = ['reports.view', $side === 'sales' ? 'operations.sales_orders.view' : 'operations.purchase_orders.view'];

        return parent::authorize();
    }
}
