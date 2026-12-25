<?php

namespace App\Actions\Collaboration;

use App\Models\Party;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class UnlinkPartyRelationship
{
    public function __construct(private TenantContext $tenant) {}

    public function execute(Party $party, int $relationshipId): void
    {
        DB::table('party_relationship_links')
            ->where('organization_id', $this->tenant->id())
            ->where('id', $relationshipId)
            ->where(function ($query) use ($party): void {
                $query
                    ->where('person_party_id', $party->id)
                    ->orWhere('company_party_id', $party->id);
            })
            ->delete();
    }
}
