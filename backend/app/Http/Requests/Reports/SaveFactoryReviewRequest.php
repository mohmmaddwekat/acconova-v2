<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\Finance\Period\ManageAccountingPeriodRequest;

class SaveFactoryReviewRequest extends LegacyManagementRangeRequest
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
            'inputs' => ['required', 'array', 'list', 'size:14'],
            'inputs.*' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'sales' => ['required', 'numeric'],
            'expenses' => ['required', 'numeric'],
            'currency' => ['required', 'string', 'size:3'],
        ];
    }
}
