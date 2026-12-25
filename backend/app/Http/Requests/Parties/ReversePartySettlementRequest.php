<?php

namespace App\Http\Requests\Parties;

/**
 * Rejecting or reversing a settlement needs finance approval rights and a reason.
 */
class ReversePartySettlementRequest extends ReviewPartySettlementRequest
{
    public function reason(): string
    {
        return (string) $this->input('reason');
    }
}
