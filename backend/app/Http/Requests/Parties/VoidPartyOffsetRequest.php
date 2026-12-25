<?php

namespace App\Http\Requests\Parties;

class VoidPartyOffsetRequest extends PartyOffsetRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }
}
