<?php

namespace App\Http\Requests\Finance\Bank;

class BankLineCandidatesRequest extends BankReconciliationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:160']];
    }
}
