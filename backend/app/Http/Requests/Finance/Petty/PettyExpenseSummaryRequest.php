<?php

namespace App\Http\Requests\Finance\Petty;

class PettyExpenseSummaryRequest extends PettyExpenseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ];
    }
}
