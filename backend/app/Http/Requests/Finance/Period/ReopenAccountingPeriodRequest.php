<?php

namespace App\Http\Requests\Finance\Period;

class ReopenAccountingPeriodRequest extends ManageAccountingPeriodRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }
}
