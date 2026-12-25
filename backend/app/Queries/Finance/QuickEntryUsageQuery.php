<?php

namespace App\Queries\Finance;

use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;

/**
 * How often each party and product has been used, so pickers can list the most used first.
 */
class QuickEntryUsageQuery
{
    /**
     * @return array{parties: array<int, int>, products: array<int, int>}
     */
    public function counts(): array
    {
        $documents = FinancialDocument::query()->whereNotIn('status', ['draft', 'voided', 'superseded']);

        $parties = (clone $documents)->whereNotNull('party_id')
            ->selectRaw('party_id, COUNT(*) as uses')->groupBy('party_id')->pluck('uses', 'party_id');

        CashMovement::query()->where('status', 'posted')->whereNotNull('party_id')
            ->selectRaw('party_id, COUNT(*) as uses')->groupBy('party_id')->pluck('uses', 'party_id')
            ->each(function ($uses, $partyId) use (&$parties): void {
                $parties[$partyId] = ($parties[$partyId] ?? 0) + $uses;
            });

        $products = FinancialDocumentLine::query()
            ->whereIn('financial_document_id', (clone $documents)->select('id'))
            ->whereNotNull('product_id')
            ->selectRaw('product_id, COUNT(*) as uses')->groupBy('product_id')->pluck('uses', 'product_id');

        return ['parties' => $parties->all(), 'products' => $products->all()];
    }
}
