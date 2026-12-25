<?php

namespace App\Services\Finance\Documents;

use App\Models\FinancialDocument;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * Document discount, totals and tax snapshots.
 */
class FinanceDocumentTotals
{
    /**
     * Spread the invoice-wide discount over the lines in proportion to what each
     * line is worth after its own discount, so tax, margins and stock valuation
     * keep working per line while the user types one discount for the whole invoice.
     */
    public function applyDocumentDiscount(FinancialDocument $document): void
    {
        $value = (float) $document->document_discount_value;

        if ($value <= 0) {
            return;
        }

        $lines = $document->lines()->with('taxRule')->orderBy('position')->get();
        $net = (float) $lines->sum(fn ($line) => (float) $line->line_subtotal - (float) $line->line_discount);

        if ($net <= 0) {
            return;
        }

        $type = $document->document_discount_type;

        if ($type === 'percent' && $value > 100) {
            throw ValidationException::withMessages([
                'document_discount_value' => ['Percentage discount must be between 0 and 100.'],
            ]);
        }

        $discount = $type === 'fixed' ? $value : $net * ($value / 100);

        if ($discount > $net + 0.00005) {
            throw ValidationException::withMessages([
                'document_discount_value' => ['The invoice discount cannot exceed the invoice subtotal after line discounts.'],
            ]);
        }

        $discount = round(min($discount, $net), 4);
        $remaining = $discount;

        foreach ($lines as $index => $line) {
            $lineNet = (float) $line->line_subtotal - (float) $line->line_discount;
            $share = $index === $lines->count() - 1
                ? $remaining
                : round($discount * ($lineNet / $net), 4);
            $share = min($share, $lineNet);
            $remaining = round($remaining - $share, 4);

            $newDiscount = (float) $line->line_discount + $share;
            $taxable = max((float) $line->line_subtotal - $newDiscount, 0);
            $taxRate = (float) $line->tax_rate;

            if ($line->taxRule?->inclusive && $taxRate > 0) {
                $tax = round($taxable - ($taxable / (1 + ($taxRate / 100))), 4);
                $total = $taxable;
            } else {
                $tax = round($taxable * ($taxRate / 100), 4);
                $total = round($taxable + $tax, 4);
            }

            $line->update([
                'line_discount' => number_format($newDiscount, 4, '.', ''),
                'line_tax' => number_format($tax, 4, '.', ''),
                'line_total' => number_format($total, 4, '.', ''),
            ]);
        }
    }

    public function recalculateTotals(FinancialDocument $document, string $shippingTotal): void
    {
        $document->load('lines');
        $subtotal = (float) $document->lines->sum(fn ($line) => (float) $line->line_subtotal);
        $discount = (float) $document->lines->sum(fn ($line) => (float) $line->line_discount);
        $tax = (float) $document->lines->sum(fn ($line) => (float) $line->line_tax);
        $linesTotal = (float) $document->lines->sum(fn ($line) => (float) $line->line_total);
        $shipping = max((float) $shippingTotal, 0);
        $total = round($linesTotal + $shipping, 4);

        $document->subtotal = number_format($subtotal, 4, '.', '');
        $document->discount_total = number_format($discount, 4, '.', '');
        $document->tax_total = number_format($tax, 4, '.', '');
        $document->shipping_total = number_format($shipping, 4, '.', '');
        $document->total = number_format($total, 4, '.', '');
        $document->paid_total = '0.0000';
        $document->balance_due = number_format($total, 4, '.', '');
        $document->credit_total = '0.0000';
        $document->save();
    }

    /** @return array<string, mixed> */
    public function ensureTaxSnapshots(FinancialDocument $document): void
    {
        $document->loadMissing('party');

        $organization =
            app(TenantContext::class)
                ->organization();

        $preferences =
            $organization->preferences
            ?? [];

        $organizationSnapshot = [
            'name' => (string) (
                $preferences['legal_name']
                ?? $organization->name
            ),
            'tax_number' => (string) (
                $preferences['vat_number']
                ?? ''
            ),
            'registration_number' => (string) (
                $preferences['commercial_registration']
                ?? ''
            ),
            'address' => (string) (
                $preferences['address']
                ?? ''
            ),
            'city' => (string) (
                $preferences['city']
                ?? ''
            ),
            'region' => '',
            'country' => (string) (
                $preferences['country']
                ?? ''
            ),
            'phone' => (string) (
                $preferences['phone']
                ?? ''
            ),
            'email' => (string) (
                $preferences['support_email']
                ?? ''
            ),
            'website' => (string) (
                $preferences['website']
                ?? ''
            ),
        ];

        $party = $document->party;

        $partySnapshot = $party
            ? [
                'name' => (string) (
                    $party->company_name
                    ?: $party->name
                    ?: ''
                ),
                'tax_number' => (string) (
                    $party->tax_number
                    ?? ''
                ),
                'registration_number' => '',
                'address' => trim(
                    implode(
                        ', ',
                        array_filter([
                            $party->address_line_1,
                            $party->address_line_2,
                        ]),
                    ),
                ),
                'city' => (string) (
                    $party->city
                    ?? ''
                ),
                'region' => (string) (
                    $party->state
                    ?? ''
                ),
                'country' => (string) (
                    $party->country_code
                    ?? ''
                ),
                'phone' => (string) (
                    $party->phone
                    ?? ''
                ),
                'email' => (string) (
                    $party->email
                    ?? ''
                ),
                'website' => '',
            ]
            : [];

        if ($document->isSale()) {
            $document->seller_tax_snapshot =
                $document->seller_tax_snapshot
                ?: $organizationSnapshot;

            $document->buyer_tax_snapshot =
                $document->buyer_tax_snapshot
                ?: $partySnapshot;
        } else {
            $document->seller_tax_snapshot =
                $document->seller_tax_snapshot
                ?: $partySnapshot;

            $document->buyer_tax_snapshot =
                $document->buyer_tax_snapshot
                ?: $organizationSnapshot;
        }

        $document->save();
    }
}
