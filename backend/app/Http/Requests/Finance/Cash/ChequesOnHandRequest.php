<?php

namespace App\Http\Requests\Finance\Cash;

class ChequesOnHandRequest extends CashMovementViewRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['exclude_id' => ['nullable', 'integer']];
    }
}
