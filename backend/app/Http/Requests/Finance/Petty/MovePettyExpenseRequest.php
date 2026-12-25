<?php

namespace App\Http\Requests\Finance\Petty;

class MovePettyExpenseRequest extends PettyExpenseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['movement_date' => ['required', 'date_format:Y-m-d']];
    }

    protected function permission(): string
    {
        return 'finance.cash.correct';
    }
}
