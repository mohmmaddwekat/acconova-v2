<?php

namespace App\Http\Requests\Finance\Period;

class CloseAccountingPeriodRequest extends ManageAccountingPeriodRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['acknowledge_open_items' => ['sometimes', 'boolean']];
    }
}
