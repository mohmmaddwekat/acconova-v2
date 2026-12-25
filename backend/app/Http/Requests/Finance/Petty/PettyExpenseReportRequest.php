<?php

namespace App\Http\Requests\Finance\Petty;

class PettyExpenseReportRequest extends PettyExpenseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ];
    }
}
