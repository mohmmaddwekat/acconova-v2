<?php

namespace App\Http\Requests\Finance\Bank;

use Illuminate\Validation\Rule;

class IndexBankStatementRequest extends BankReconciliationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['nullable', Rule::in(['unmatched', 'matched', 'ignored', 'all'])]];
    }

    public function status(): string
    {
        return $this->validated('status') ?? 'unmatched';
    }
}
