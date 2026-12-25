<?php

namespace App\Services\Finance\Documents;

use App\Models\FinancialDocument; /**
 * Warnings shown before a finance document is issued.
 */
class FinanceDocumentWarnings
{
    /** @return list<string> */
    public function warnings(FinancialDocument $document): array
    {
        $document->loadMissing('lines.product');
        $warnings = [];

        foreach ($document->lines as $line) {
            $product = $line->product;

            if (! $product) {
                continue;
            }

            $baseline = (float) ($document->isSale() ? $product->unit_price : $product->cost_price);
            $entered = (float) $line->unit_price;

            if ($baseline <= 0 || $entered <= 0) {
                continue;
            }

            $ratio = $entered / $baseline;

            if ($ratio >= 5 || $ratio <= 0.2) {
                $warnings[] = sprintf(
                    '%s: entered unit price %s differs sharply from the catalog reference %s.',
                    $line->description,
                    $line->unit_price,
                    $document->isSale() ? $product->unit_price : $product->cost_price,
                );
            }
        }

        if (
            $document->isSale()
            && (float) $document->tax_total > 0
            && trim(
                (string) (
                    $document->seller_tax_snapshot['tax_number']
                    ?? ''
                ),
            ) === ''
        ) {
            $warnings[] =
                'This invoice contains tax but the seller tax/VAT number is missing from the tax invoice details.';
        }

        /*
         * Same-day duplicates are blocked outright (see assertNoSameDayInvoice), so
         * the only remaining duplicate signal is a repeated supplier invoice number.
         * Invoices a few days apart with the same amount are normal and not flagged.
         */
        if ($document->kind === 'purchase_invoice' && $document->external_number) {
            $duplicates = FinancialDocument::query()
                ->where('id', '!=', $document->id)
                ->when($document->corrected_from_id, fn ($query) => $query->where('id', '!=', $document->corrected_from_id))
                ->where('kind', 'purchase_invoice')
                ->where('party_id', $document->party_id)
                ->whereIn('status', [
                    'issued',
                    'partially_paid',
                    'paid',
                    'overpaid',
                ])
                ->where('external_number', $document->external_number)
                ->latest('id')
                ->limit(3)
                ->get([
                    'id',
                    'number',
                    'external_number',
                    'issue_date',
                    'total',
                ]);

            foreach ($duplicates as $duplicate) {
                $warnings[] = sprintf(
                    'Possible duplicate purchase invoice: %s%s on %s for %s.',
                    $duplicate->number,
                    $duplicate->external_number
                        ? ' / supplier ref '.$duplicate->external_number
                        : '',
                    $duplicate->issue_date?->format('Y-m-d') ?? 'unknown date',
                    $duplicate->total,
                );
            }
        }

        return $warnings;
    }
}
