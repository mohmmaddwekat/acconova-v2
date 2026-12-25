<?php

namespace App\Http\Requests\Finance\Funds;

class DistributePartnerProfitRequest extends FundsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from', 'before_or_equal:today'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_to', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirmed' => ['required', 'accepted'],
        ];
    }
}
