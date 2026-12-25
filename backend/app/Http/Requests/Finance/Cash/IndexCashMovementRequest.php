<?php

namespace App\Http\Requests\Finance\Cash;

use Illuminate\Validation\Rule;

class IndexCashMovementRequest extends CashMovementViewRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'direction' => ['nullable', Rule::in(['incoming', 'outgoing'])],
            'status' => ['nullable', Rule::in(['draft', 'posted', 'reversed'])],
            'category' => ['nullable', 'string', 'max:48'],
            'party_id' => ['nullable', 'integer'],
            'petty' => ['sometimes', 'boolean'],
            'misc' => ['sometimes', 'boolean'],
            'exclude_petty' => ['sometimes', 'boolean'],
            'government' => ['sometimes', 'boolean'],
            'method' => ['nullable', 'string', 'max:32'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', Rule::in(['number', 'date', 'party', 'category', 'method', 'reference', 'amount', 'status'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:10,100'],
        ];
    }
}
