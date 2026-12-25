<?php

namespace App\Http\Requests\Finance\Petty;

use App\Services\Finance\PettyExpenseCategories;
use Illuminate\Validation\Rule;

class StorePettyExpensesRequest extends PettyExpenseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'movement_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:movement_date'],
            'entries' => ['required', 'array', 'min:1', 'max:100'],
            'entries.*.category' => ['required', Rule::in(PettyExpenseCategories::ALL)],
            'entries.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'entries.*.notes' => ['nullable', 'string', 'max:1000'],
            'entries.*.item' => ['nullable', 'string', 'max:80'],
        ];
    }

    protected function permission(): string
    {
        return 'finance.cash.pay';
    }
}
