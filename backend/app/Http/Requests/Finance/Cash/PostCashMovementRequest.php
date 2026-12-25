<?php

namespace App\Http\Requests\Finance\Cash;

class PostCashMovementRequest extends CashMovementRecordRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['acknowledge_duplicate' => ['sometimes', 'boolean']];
    }
}
