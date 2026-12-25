<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;

/**
 * An offset action on one party: the party is found and must be viewable by the user.
 */
class PartyOffsetPartyRequest extends PartyOffsetRequest
{
    private ?Party $party = null;

    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        $this->party = Party::with('roles')->findOrFail($this->route('party'));

        return (bool) $this->user()?->can('view', $this->party);
    }

    public function party(): Party
    {
        return $this->party;
    }

    public function amount(): ?float
    {
        return $this->validated('amount') !== null ? (float) $this->validated('amount') : null;
    }
}
