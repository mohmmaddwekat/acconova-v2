<?php

namespace App\Http\Requests\Finance\Funds;

class IndexPartnersRequest extends ViewFundsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            'partner_id' => ['nullable', 'integer'],
        ];
    }
}
