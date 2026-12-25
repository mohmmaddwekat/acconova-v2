<?php

namespace App\Queries\Finance;

use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Party;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * The price to suggest for a product on a new invoice: the party's own price,
 * else what they paid last time, else the catalog price.
 */
class ReferencePriceQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @return array{source: string, unit_price: mixed, document_number: ?string, issue_date: ?string}
     */
    public function for(string $kind, int $partyId, int $productId): array
    {
        $party = Party::query()->usableForNewBusiness()->findOrFail($partyId);
        $product = Product::query()->usableForNewBusiness()->findOrFail($productId);
        $isSale = $kind === 'sale_invoice';

        if ($isSale) {
            $override = DB::table('party_product_prices')
                ->where('organization_id', $this->tenant->id())
                ->where('party_id', $party->id)
                ->where('product_id', $product->id)
                ->first();

            if ($override) {
                return $this->price('party_override', $override->unit_price);
            }
        }

        $document = FinancialDocument::query()
            ->where('party_id', $party->id)
            ->where('kind', $kind)
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid'])
            ->whereHas('lines', fn ($query) => $query->where('product_id', $product->id))
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->first();

        $line = $document
            ? FinancialDocumentLine::query()
                ->where('financial_document_id', $document->id)
                ->where('product_id', $product->id)
                ->orderByDesc('id')
                ->first()
            : null;

        if ($line) {
            return $this->price('party_history', $line->unit_price, $document->number, $document->issue_date?->format('Y-m-d'));
        }

        return $this->price('catalog', $isSale ? $product->unit_price : $product->cost_price);
    }

    /**
     * @return array{source: string, unit_price: mixed, document_number: ?string, issue_date: ?string}
     */
    private function price(string $source, mixed $unitPrice, ?string $number = null, ?string $date = null): array
    {
        return ['source' => $source, 'unit_price' => $unitPrice, 'document_number' => $number, 'issue_date' => $date];
    }
}
