<?php

namespace App\Http\Requests\Finance\Funds;

class SaveSavingsGroupRequest extends FundsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'payout_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:ends_on'],
            'installment' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999'],
            'installments' => ['required', 'integer', 'min:1', 'max:600'],
            'expected_payout' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
