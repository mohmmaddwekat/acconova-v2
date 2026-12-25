<?php

namespace App\Http\Requests\Parties;

/**
 * Changing a party's special prices needs permission to update the party.
 */
class ManagePartyPriceRequest extends PartyPriceRequest
{
    protected string $ability = 'update';
}
