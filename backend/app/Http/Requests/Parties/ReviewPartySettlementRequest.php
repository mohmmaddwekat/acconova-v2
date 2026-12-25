<?php

namespace App\Http\Requests\Parties;

/**
 * Approving a settlement needs finance approval rights.
 */
class ReviewPartySettlementRequest extends PartySettlementRequest
{
    protected array $permissions = ['finance.approvals.review'];
}
