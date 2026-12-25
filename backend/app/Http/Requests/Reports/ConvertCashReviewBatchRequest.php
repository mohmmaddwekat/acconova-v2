<?php

namespace App\Http\Requests\Reports;

class ConvertCashReviewBatchRequest extends ConvertCashReviewRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'in:cash,bank_transfer'],
            'confirmed' => ['required', 'accepted'],
            'entries' => ['required', 'array', 'min:1', 'max:100'],
            'entries.*.id' => ['required', 'integer', 'distinct'],
            'entries.*.amount' => ['required', 'numeric', 'gt:0'],
            'entries.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
