<?php

namespace App\Http\Requests\Finance\Funds;

use App\Services\Finance\PartnerCashEntries;
use Illuminate\Validation\Rule;

class SavePartnerEntryRequest extends FundsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'partner_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in([...PartnerCashEntries::INCOMING, ...PartnerCashEntries::OUTGOING])],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', 'in:cash,bank_transfer'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirmed' => ['required', 'accepted'],
        ];
    }
}
