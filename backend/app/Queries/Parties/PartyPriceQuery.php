<?php

namespace App\Queries\Parties;

use App\Models\Party;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PartyPriceQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The special prices set for a party, by product name.
     *
     * @return Collection<int, object>
     */
    public function list(Party $party): Collection
    {
        return DB::table('party_product_prices as ppp')
            ->join('products as p', 'p.id', '=', 'ppp.product_id')
            ->where('ppp.organization_id', $this->tenant->id())
            ->where('ppp.party_id', $party->id)
            ->orderBy('p.name')
            ->get(['ppp.product_id', 'p.name as product_name', 'p.sku', 'ppp.unit_price', 'ppp.currency', 'ppp.note', 'ppp.updated_at']);
    }

    /**
     * Products whose last invoiced price to this party differs from the special price on file.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function suggestions(Party $party): Collection
    {
        $lastUsed = DB::table('financial_document_lines as fdl')
            ->join('financial_documents as fd', 'fd.id', '=', 'fdl.financial_document_id')
            ->join('products as p', 'p.id', '=', 'fdl.product_id')
            ->where('fd.organization_id', $this->tenant->id())
            ->where('fd.party_id', $party->id)
            ->where('fd.kind', 'sale_invoice')
            ->whereIn('fd.status', ['issued', 'paid', 'partially_paid', 'overpaid'])
            ->whereNotNull('fdl.product_id')
            ->where('fdl.unit_price', '>', 0)
            ->orderBy('fd.issue_date', 'desc')
            ->get(['fdl.product_id', 'fdl.unit_price', 'p.name as product_name', 'p.sku', 'fd.issue_date'])
            ->unique('product_id');

        $custom = DB::table('party_product_prices')
            ->where('organization_id', $this->tenant->id())->where('party_id', $party->id)
            ->pluck('unit_price', 'product_id');

        return $lastUsed
            ->filter(fn ($row): bool => $custom->get($row->product_id) !== null && abs((float) $row->unit_price - (float) $custom->get($row->product_id)) > 0.0001)
            ->values()
            ->map(fn ($row): array => [
                'product_id' => $row->product_id,
                'product_name' => $row->product_name,
                'sku' => $row->sku,
                'stored_price' => (string) $custom->get($row->product_id),
                'last_used_price' => (string) $row->unit_price,
                'last_invoice_date' => $row->issue_date,
            ]);
    }
}
