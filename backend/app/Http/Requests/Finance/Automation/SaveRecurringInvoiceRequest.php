<?php

namespace App\Http\Requests\Finance\Automation;

use App\Http\Requests\Finance\Document\ManageFinanceDocumentRequest;
use Illuminate\Validation\Rule;

class SaveRecurringInvoiceRequest extends ManageFinanceDocumentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'frequency' => ['required', Rule::in(['weekly', 'monthly', 'quarterly'])],
            'interval' => ['sometimes', 'integer', 'between:1,12'],
            'next_run_on' => ['required', 'date', 'after_or_equal:today'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:next_run_on'],
        ];
    }
}
