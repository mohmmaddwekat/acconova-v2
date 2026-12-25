<?php

namespace App\Actions\Parties;

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SavePartyPrice
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Set (or replace) the special price of a product for a party, in the workspace currency.
     *
     * @param  array<string, mixed>  $data  validated product_id, unit_price and note
     */
    public function execute(User $user, Party $party, array $data): void
    {
        $product = Product::query()->usableForNewBusiness()->findOrFail((int) $data['product_id']);
        $organization = $this->tenant->organization();

        DB::table('party_product_prices')->updateOrInsert(
            ['organization_id' => $organization->id, 'party_id' => $party->id, 'product_id' => $product->id],
            [
                'unit_price' => $data['unit_price'],
                'currency' => strtoupper((string) ($organization->preferences['currency'] ?? 'ILS')),
                'note' => isset($data['note']) ? trim((string) $data['note']) ?: null : null,
                'created_by' => $user->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}
