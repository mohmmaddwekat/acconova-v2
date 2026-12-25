<?php

namespace App\Http\Requests\Finance\Bank;

class MatchBankLineRequest extends BankReconciliationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['cash_movement_id' => ['required', 'integer']];
    }
}
