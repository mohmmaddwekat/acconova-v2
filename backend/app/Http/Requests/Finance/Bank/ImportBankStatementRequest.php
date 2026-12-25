<?php

namespace App\Http\Requests\Finance\Bank;

class ImportBankStatementRequest extends BankReconciliationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:1000'],
            'lines.*.bank_account_label' => ['nullable', 'string', 'max:160'],
            'lines.*.transaction_date' => ['required', 'date_format:Y-m-d'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.reference' => ['nullable', 'string', 'max:160'],
            'lines.*.amount' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'lines.*.currency' => ['required', 'regex:/^[A-Z]{3}$/'],
        ];
    }
}
