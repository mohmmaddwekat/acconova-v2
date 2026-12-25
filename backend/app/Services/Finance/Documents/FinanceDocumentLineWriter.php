<?php

namespace App\Services\Finance\Documents;

use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Product;
use App\Models\TaxRule;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes document lines and keeps customer prices in sync.
 */
class FinanceDocumentLineWriter
{
    public function syncLines(FinancialDocument $document, array $lines): void
    {
        $document->lines()->delete();

        $productIds = collect($lines)
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id) => (int) $id);

        if ($productIds->count() !== $productIds->unique()->count()) {
            throw ValidationException::withMessages([
                'lines' => ['The same product cannot appear twice on one invoice. Increase the quantity on the existing line instead.'],
            ]);
        }

        $manualDescriptions = collect($lines)
            ->filter(fn (array $line): bool => empty($line['product_id']))
            ->map(fn (array $line): string => mb_strtolower(trim((string) ($line['description'] ?? ''))))
            ->filter();

        if ($manualDescriptions->count() !== $manualDescriptions->unique()->count()) {
            throw ValidationException::withMessages([
                'lines' => ['The same manual line cannot appear twice on one invoice. Increase the quantity or edit the existing line instead.'],
            ]);
        }

        foreach (array_values($lines) as $index => $line) {
            $product = isset($line['product_id']) && $line['product_id']
                ? Product::query()->findOrFail((int) $line['product_id'])
                : null;

            $taxRule = isset($line['tax_rule_id']) && $line['tax_rule_id']
                ? TaxRule::query()->findOrFail((int) $line['tax_rule_id'])
                : null;

            if ($taxRule) {
                $requiredScope = $document->isSale() ? 'sales' : 'purchases';

                if (
                    ! $taxRule->active
                    || ! in_array($taxRule->applies_to, ['both', $requiredScope], true)
                    || ($taxRule->effective_from && $document->issue_date->lt($taxRule->effective_from))
                    || ($taxRule->effective_to && $document->issue_date->gt($taxRule->effective_to))
                ) {
                    throw ValidationException::withMessages([
                        "lines.$index.tax_rule_id" => ['The selected tax rule is not valid for this document date and transaction type.'],
                    ]);
                }
            }

            $warehouseId = $line['warehouse_id'] ?? $document->warehouse_id;

            if ($warehouseId) {
                Warehouse::query()->findOrFail((int) $warehouseId);
            }

            if (! $product && trim((string) ($line['description'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    "lines.$index.description" => ['A description is required for a manual line.'],
                ]);
            }

            $quantity = (float) $line['quantity'];
            $unitPrice = (float) $line['unit_price'];
            $priceStatus = $document->isPurchase()
                ? ($line['price_status'] ?? 'final')
                : 'final';
            $discountType = in_array(
                ($line['discount_type'] ?? 'percent'),
                ['percent', 'fixed'],
                true,
            )
                ? ($line['discount_type'] ?? 'percent')
                : 'percent';
            $discountValue = (float) (
                $line['discount_value']
                ?? $line['discount_percent']
                ?? 0
            );
            $subtotal = round($quantity * $unitPrice, 4);

            if ($discountType === 'percent' && ($discountValue < 0 || $discountValue > 100)) {
                throw ValidationException::withMessages([
                    "lines.$index.discount_value" => ['Percentage discount must be between 0 and 100.'],
                ]);
            }

            if ($discountType === 'fixed' && ($discountValue < 0 || $discountValue > $subtotal)) {
                throw ValidationException::withMessages([
                    "lines.$index.discount_value" => ['Fixed discount cannot exceed the line subtotal.'],
                ]);
            }

            $discountPercent = $discountType === 'percent'
                ? $discountValue
                : 0;
            $discount = $discountType === 'fixed'
                ? round($discountValue, 4)
                : round($subtotal * ($discountValue / 100), 4);
            $taxRate = (float) ($taxRule?->rate ?? $line['tax_rate'] ?? 0);
            $taxable = max($subtotal - $discount, 0);

            if ($taxRule?->inclusive && $taxRate > 0) {
                $tax = round($taxable - ($taxable / (1 + ($taxRate / 100))), 4);
                $total = $taxable;
            } else {
                $tax = round($taxable * ($taxRate / 100), 4);
                $total = round($taxable + $tax, 4);
            }

            $affectsInventory = (bool) ($line['affects_inventory'] ?? false);

            if ($affectsInventory && (! $product || ! $product->tracksInventory() || ! $warehouseId)) {
                throw ValidationException::withMessages([
                    "lines.$index.affects_inventory" => ['Inventory impact requires a tracked product and warehouse.'],
                ]);
            }

            FinancialDocumentLine::create([
                'financial_document_id' => $document->id,
                'product_id' => $product?->id,
                'warehouse_id' => $warehouseId,
                'tax_rule_id' => $taxRule?->id,
                'position' => $index + 1,
                'description' => $line['description'] ?? $product?->name ?? 'Line item',
                'sku_snapshot' => $product?->sku,
                'unit_snapshot' => $line['unit'] ?? $product?->unit,
                'quantity' => number_format($quantity, 4, '.', ''),
                'unit_price' => number_format($unitPrice, 4, '.', ''),
                'cost_price_snapshot' => $product?->cost_price,
                'price_status' => $priceStatus,
                'discount_percent' => number_format($discountPercent, 4, '.', ''),
                'discount_type' => $discountType,
                'discount_value' => number_format($discountValue, 4, '.', ''),
                'tax_name_snapshot' => $taxRule?->name,
                'tax_rate' => number_format($taxRate, 4, '.', ''),
                'line_subtotal' => number_format($subtotal, 4, '.', ''),
                'line_discount' => number_format($discount, 4, '.', ''),
                'line_tax' => number_format($tax, 4, '.', ''),
                'line_total' => number_format($total, 4, '.', ''),
                'affects_inventory' => $affectsInventory,
            ]);
        }
    }

    /**
     * Keeps existing customer-specific prices aligned with the price actually
     * invoiced. Only products that already have a special price are touched.
     */
    public function syncCustomerPrices(FinancialDocument $document): void
    {
        if (! $document->isSale() || $document->is_misc_sale || ! $document->party_id) {
            return;
        }

        $latestByProduct = $document->lines
            ->whereNotNull('product_id')
            ->where('unit_price', '>', 0)
            ->sortBy('position')
            ->keyBy('product_id');

        if ($latestByProduct->isEmpty()) {
            return;
        }

        $stored = DB::table('party_product_prices')
            ->where('organization_id', $document->organization_id)
            ->where('party_id', $document->party_id)
            ->whereIn('product_id', $latestByProduct->keys())
            ->pluck('unit_price', 'product_id');

        foreach ($stored as $productId => $storedPrice) {
            $invoiced = (float) $latestByProduct[$productId]->unit_price;

            if (abs($invoiced - (float) $storedPrice) <= 0.0001) {
                continue;
            }

            DB::table('party_product_prices')
                ->where('organization_id', $document->organization_id)
                ->where('party_id', $document->party_id)
                ->where('product_id', $productId)
                ->update([
                    'unit_price' => $latestByProduct[$productId]->unit_price,
                    'updated_at' => now(),
                ]);
        }
    }
}
