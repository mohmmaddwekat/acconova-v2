<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\Finance\Period\ManageAccountingPeriodRequest;

class SaveReportCostRequest extends LegacyManagementRangeRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && ManageAccountingPeriodRequest::canManage();
    }

    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            'currency' => ['required', 'string', 'size:3'],
            'reference' => ['required', 'string', 'max:80'],
            'fingerprint' => ['required', 'string', 'size:64'],
            'unit_cost' => ['present', 'nullable', 'numeric', 'decimal:0,8', 'gt:0', 'max:999999999999'],
            'expected_id' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
