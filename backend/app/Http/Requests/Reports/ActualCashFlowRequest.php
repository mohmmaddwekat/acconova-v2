<?php

namespace App\Http\Requests\Reports;

class ActualCashFlowRequest extends ActualCashFlowPageRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'branch' => ['nullable', 'string', 'max:120'],
        ];
    }
}
