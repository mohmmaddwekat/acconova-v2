<?php

namespace App\Queries\Collections;

use App\Models\CollectionContact;
use App\Models\Party;
use Illuminate\Database\Eloquent\Collection;

class CollectionContactsQuery
{
    /**
     * The 30 most recent collection contacts logged against a party.
     *
     * @return Collection<int, CollectionContact>
     */
    public function recentFor(Party $party): Collection
    {
        return CollectionContact::query()
            ->where('party_id', $party->id)
            ->latest('contacted_at')
            ->limit(30)
            ->get();
    }
}
