<?php

namespace App\Actions\Parties;

use App\Models\Party;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class DeletePartyPrice
{
    public function __construct(private TenantContext $tenant) {}

    public function execute(Party $party, int $productId): void
    {
        DB::table('party_product_prices')
            ->where('organization_id', $this->tenant->id())->where('party_id', $party->id)->where('product_id', $productId)
            ->delete();
    }
}
