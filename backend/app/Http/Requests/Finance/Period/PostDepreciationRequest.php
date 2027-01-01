<?php

namespace App\Http\Requests\Finance\Period;

class PostDepreciationRequest extends ManageAccountingPeriodRequest
{
    public function rules(): array
    {
        return [
            'through' => ['required', 'date_format:Y-m', 'before:'.today()->format('Y-m')],
            'confirm' => ['accepted'],
        ];
    }
}
