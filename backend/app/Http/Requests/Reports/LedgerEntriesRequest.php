<?php

namespace App\Http\Requests\Reports;

use App\Services\Finance\LedgerAccounts;
use Illuminate\Validation\Rule;

class LedgerEntriesRequest extends LedgerRangeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'account' => ['required', 'string', Rule::in(array_keys(LedgerAccounts::ALL))],
            'category' => ['nullable', 'string', 'max:40'],
        ];
    }
}
