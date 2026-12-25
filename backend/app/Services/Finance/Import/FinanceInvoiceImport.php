<?php

namespace App\Services\Finance\Import;

use App\Models\FinancialDocument;
use App\Models\Product;
use App\Services\Finance\FinanceDocumentService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Throwable;

/**
 * Imports sales and purchase invoices from a spreadsheet.
 */
class FinanceInvoiceImport
{
    /** @return array{created:int, skipped:int, errors:list<array{row:int,message:string}>} */
    public function importInvoices(
        array $rows,
        string $kind,
        int $actorId,
        FinanceDocumentService $documents,
    ): array {
        $currency = strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
        $role = $kind === 'sale_invoice' ? 'customer' : 'supplier';
        $groups = [];

        foreach ($rows as $index => $row) {
            $key = trim((string) ($row['document_key'] ?? ''));
            if ($key === '') {
                $groups['__invalid_'.$index][] = ['_row' => $index + 2, ...$row];

                continue;
            }
            $groups[$key][] = ['_row' => $index + 2, ...$row];
        }

        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($groups as $key => $group) {
            $first = $group[0];

            try {
                DB::transaction(function () use (
                    $key,
                    $group,
                    $first,
                    $kind,
                    $role,
                    $currency,
                    $actorId,
                    $documents,
                    &$created,
                    &$skipped
                ): void {
                    if (str_starts_with($key, '__invalid_')) {
                        throw new RuntimeException('document_key is required.');
                    }

                    $partyName = trim((string) ($first['party_name'] ?? ''));
                    $issueDate = app(FinanceImportSheet::class)->date($first['issue_date'] ?? null);
                    $externalNumber = trim((string) ($first['external_number'] ?? '')) ?: $key;

                    if ($partyName === '' || $issueDate === null) {
                        throw new RuntimeException('party_name and issue_date are required.');
                    }

                    $duplicate = FinancialDocument::query()
                        ->where('kind', $kind)
                        ->where('external_number', $externalNumber)
                        ->exists();

                    if ($duplicate) {
                        $skipped++;

                        return;
                    }

                    $party = app(FinanceImportSheet::class)->findOrCreateParty($partyName, $role);
                    $lines = [];

                    foreach ($group as $row) {
                        $productSku = trim((string) ($row['product_sku'] ?? ''));
                        $productName = trim((string) ($row['product_name'] ?? ''));
                        $product = null;

                        if ($productSku !== '') {
                            $product = Product::query()
                                ->usableForNewBusiness()
                                ->where('sku', $productSku)
                                ->first();
                        }

                        if (! $product && $productName !== '') {
                            $product = Product::query()
                                ->usableForNewBusiness()
                                ->where('name', $productName)
                                ->first();
                        }

                        $description = trim((string) ($row['line_description'] ?? ''))
                            ?: $product?->name
                            ?: '';
                        $quantity = app(FinanceImportSheet::class)->decimal($row['quantity'] ?? null);
                        $unitPrice = app(FinanceImportSheet::class)->decimal($row['unit_price'] ?? null);

                        if ($description === '' || $quantity === null || $unitPrice === null || (float) $quantity <= 0 || (float) $unitPrice < 0) {
                            throw new RuntimeException('Every line needs a description or matched product, quantity > 0, and unit_price >= 0.');
                        }

                        $discountType = $this->normalizeDiscountType(
                            $row['discount_type'] ?? null,
                        );
                        $discountValue = app(FinanceImportSheet::class)->decimal(
                            $row['discount_value']
                            ?? $row['discount_percent']
                            ?? null,
                        ) ?? '0';
                        $taxRate = app(FinanceImportSheet::class)->decimal($row['tax_rate'] ?? null)
                            ?? $product?->tax_rate
                            ?? '0';

                        if (
                            $discountType === 'percent'
                            && ((float) $discountValue < 0 || (float) $discountValue > 100)
                        ) {
                            throw new RuntimeException('Percentage discount must be between 0 and 100.');
                        }

                        if ((float) $discountValue < 0 || (float) $taxRate < 0 || (float) $taxRate > 100) {
                            throw new RuntimeException('Discount cannot be negative and tax_rate must be between 0 and 100.');
                        }

                        $unit = trim((string) ($row['unit'] ?? ''))
                            ?: $product?->unit
                            ?: null;
                        $lineKey = ($product?->id
                            ? 'product:'.$product->id
                            : 'manual:'.mb_strtolower($description))
                            .'|'.$unitPrice.'|'.$discountType.'|'.$discountValue.'|'.$taxRate;
                        $existingIndex = null;

                        foreach ($lines as $lineIndex => $existingLine) {
                            if (($existingLine['_import_key'] ?? null) === $lineKey) {
                                $existingIndex = $lineIndex;
                                break;
                            }
                        }

                        if ($existingIndex !== null) {
                            $lines[$existingIndex]['quantity'] = number_format(
                                (float) $lines[$existingIndex]['quantity'] + (float) $quantity,
                                4,
                                '.',
                                '',
                            );

                            continue;
                        }

                        $lines[] = [
                            '_import_key' => $lineKey,
                            'product_id' => $product?->id,
                            'warehouse_id' => null,
                            'tax_rule_id' => null,
                            'description' => $description,
                            'unit' => $unit,
                            'quantity' => $quantity,
                            'unit_price' => $unitPrice,
                            'price_status' => 'final',
                            'discount_percent' => $discountType === 'percent'
                                ? $discountValue
                                : '0',
                            'discount_type' => $discountType,
                            'discount_value' => $discountValue,
                            'tax_rate' => $taxRate,
                            'affects_inventory' => false,
                        ];
                    }

                    $lines = array_map(function (array $line): array {
                        unset($line['_import_key']);

                        return $line;
                    }, $lines);

                    $draft = $documents->createDraft([
                        'kind' => $kind,
                        'party_id' => $party->id,
                        'warehouse_id' => null,
                        'department_id' => null,
                        'external_number' => $externalNumber,
                        'issue_date' => $issueDate,
                        'due_date' => app(FinanceImportSheet::class)->date($first['due_date'] ?? null),
                        'activity_type' => 'trade',
                        'market_type' => 'local',
                        'branch_label' => null,
                        'currency' => $currency,
                        'exchange_rate' => '1',
                        'shipping_total' => app(FinanceImportSheet::class)->decimal($first['shipping_total'] ?? null) ?? '0',
                        'payment_terms' => null,
                        'notes' => trim((string) ($first['notes'] ?? '')) ?: 'Imported from legacy finance data',
                        'internal_notes' => 'Legacy import key: '.$key,
                        'lines' => $lines,
                    ], $actorId);

                    $documents->issue($draft, $actorId, true);
                    $created++;
                }, 3);
            } catch (Throwable $exception) {
                $skipped++;
                app(FinanceImportSheet::class)->pushError($errors, (int) $first['_row'], $exception->getMessage());
            }
        }

        return compact('created', 'skipped', 'errors');
    }

    public function normalizeDiscountType(mixed $value): string
    {
        $mode = mb_strtolower(trim((string) $value));

        return match ($mode) {
            '', 'percent', 'percentage', '%', 'نسبة', 'نسبة مئوية' => 'percent',
            'fixed', 'fixed_amount', 'amount', 'مبلغ', 'مبلغ ثابت' => 'fixed',
            default => throw new RuntimeException('discount_type must be percent or fixed.'),
        };
    }
}
