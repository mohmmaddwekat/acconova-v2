<?php

namespace App\Http\Requests\Parties;

class VoidPartyAdjustmentRequest extends PartyAdjustmentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }
}
