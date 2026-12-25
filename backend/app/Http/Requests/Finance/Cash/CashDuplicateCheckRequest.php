<?php

namespace App\Http\Requests\Finance\Cash;

use Illuminate\Validation\Rule;

class CashDuplicateCheckRequest extends CashMovementViewRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::in(['incoming', 'outgoing'])],
            'party_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:160'],
            'exclude_id' => ['nullable', 'integer'],
        ];
    }
}
