<?php

namespace App\Http\Requests\Finance\Funds;

class SavePartnerRequest extends FundsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'ownership_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'profit_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
        ];
    }
}
