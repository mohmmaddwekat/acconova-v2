<?php

namespace App\Http\Requests\Parties;

class PreviewPartyOffsetRequest extends PartyOffsetPartyRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999999']];
    }
}
