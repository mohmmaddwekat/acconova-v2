<?php

namespace App\Http\Requests\Finance\Petty;

class DeletePettyExpensesRequest extends PettyExpenseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ];
    }

    protected function permission(): string
    {
        return 'finance.cash.correct';
    }
}
