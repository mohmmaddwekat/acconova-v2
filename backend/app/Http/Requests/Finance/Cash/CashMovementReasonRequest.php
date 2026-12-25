<?php

namespace App\Http\Requests\Finance\Cash;

class CashMovementReasonRequest extends CorrectionPermissionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:1000']];
    }
}
