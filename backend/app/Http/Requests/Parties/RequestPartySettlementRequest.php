<?php

namespace App\Http\Requests\Parties;

/**
 * Requesting a settlement needs both sales and purchases management.
 */
class RequestPartySettlementRequest extends PartySettlementRequest
{
    protected array $permissions = ['finance.sales.manage', 'finance.purchases.manage'];
}
