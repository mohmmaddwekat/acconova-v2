<?php

namespace App\Http\Requests\Finance;

use App\Services\Finance\FinanceDocumentAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for FinanceDocumentController::index.
 */
class IndexFinanceDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function passedValidation(): void
    {
        FinanceDocumentAccess::authorizeKind($this->user(), $this->validated('kind'), false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['sale_invoice', 'purchase_invoice'])],
            'status' => ['nullable', Rule::in(['draft', 'issued', 'partially_paid', 'paid', 'overpaid', 'superseded', 'voided'])],
            'party_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:120'],
            'overdue_only' => ['sometimes', 'boolean'],
            'open_only' => ['sometimes', 'boolean'],
            // Reports count issued documents only; the invoice list still shows drafts.
            'exclude_drafts' => ['sometimes', 'boolean'],
            'misc' => ['sometimes', 'boolean'],
            'min_total' => ['nullable', 'numeric', 'min:0'],
            'max_total' => ['nullable', 'numeric', 'min:0'],
            'due_after' => ['nullable', 'date'],
            'due_before' => ['nullable', 'date'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'sort' => ['nullable', Rule::in(['number', 'party', 'issue_date', 'due_date', 'total', 'paid', 'outstanding', 'status'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:10,100'],
        ];
    }
}
