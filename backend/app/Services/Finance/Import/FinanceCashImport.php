<?php

namespace App\Services\Finance\Import;

use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\Party;
use App\Services\Finance\CashMovementService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Throwable;

/**
 * Imports cash movements from a spreadsheet.
 */
class FinanceCashImport
{
    /** @return array{created:int, skipped:int, errors:list<array{row:int,message:string}>} */
    public function importCash(array $rows, int $actorId, CashMovementService $cash): array
    {
        $currency = strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            try {
                DB::transaction(function () use ($row, $currency, $actorId, $cash, &$created, &$skipped): void {
                    $movementKey = trim((string) ($row['movement_key'] ?? ''));
                    $direction = strtolower(trim((string) ($row['direction'] ?? '')));
                    $category = strtolower(trim((string) ($row['category'] ?? '')));
                    $amount = app(FinanceImportSheet::class)->decimal($row['amount'] ?? null);
                    $movementDate = app(FinanceImportSheet::class)->date($row['movement_date'] ?? null);
                    $method = $this->normalizeMethod($row['method'] ?? null);

                    if ($movementKey === '' || ! in_array($direction, ['incoming', 'outgoing'], true) || $amount === null || (float) $amount <= 0 || $movementDate === null || $method === null) {
                        throw new RuntimeException('movement_key, direction, amount > 0, movement_date, and method are required.');
                    }

                    $allowed = [
                        'customer_receipt', 'supplier_payment', 'raw_material', 'goods_for_resale',
                        'packaging', 'operating_expense', 'rent', 'utilities', 'shipping_customs',
                        'maintenance', 'marketing', 'tax_payment', 'government_fee', 'loan',
                        'capital', 'asset_purchase', 'asset_sale', 'refund', 'other_income',
                        'other_expense', 'other',
                    ];

                    if (! in_array($category, $allowed, true)) {
                        throw new RuntimeException('Unsupported category: '.$category);
                    }

                    $incomingOnly = ['customer_receipt', 'capital', 'loan', 'asset_sale', 'refund', 'other_income'];
                    $outgoingOnly = [
                        'supplier_payment', 'raw_material', 'goods_for_resale', 'packaging',
                        'operating_expense', 'rent', 'utilities', 'shipping_customs',
                        'maintenance', 'marketing', 'tax_payment', 'government_fee',
                        'asset_purchase', 'other_expense',
                    ];

                    if ($direction === 'incoming' && in_array($category, $outgoingOnly, true)) {
                        throw new RuntimeException('Incoming movements cannot use an outgoing-only category.');
                    }

                    if ($direction === 'outgoing' && in_array($category, $incomingOnly, true)) {
                        throw new RuntimeException('Outgoing movements cannot use an incoming-only category.');
                    }

                    $reference = trim((string) ($row['reference'] ?? '')) ?: $movementKey;

                    /*
                     * Match on reference and date only: same-day cash for one party is
                     * merged into a single movement, so its amount no longer equals the
                     * imported row and an amount match would import it twice on retry.
                     */
                    $duplicate = CashMovement::query()
                        ->where('reference', $reference)
                        ->whereDate('movement_date', $movementDate)
                        ->exists();

                    if ($duplicate) {
                        $skipped++;

                        return;
                    }

                    $partyName = trim((string) ($row['party_name'] ?? ''));
                    $party = null;

                    if ($partyName !== '') {
                        $party = app(FinanceImportSheet::class)->findOrCreateParty(
                            $partyName,
                            $direction === 'incoming' ? 'customer' : 'supplier',
                        );
                    }

                    if (in_array($category, ['customer_receipt', 'supplier_payment'], true) && ! $party) {
                        throw new RuntimeException('party_name is required for customer_receipt and supplier_payment.');
                    }

                    $allocations = [];
                    $invoiceReferences = array_values(array_filter(array_map(
                        'trim',
                        preg_split('/[;|,]+/', (string) ($row['invoice_external_number'] ?? '')) ?: [],
                    )));
                    $remainingToAllocate = (float) $amount;

                    foreach ($invoiceReferences as $invoiceReference) {
                        $requiredKind = $direction === 'incoming' ? 'sale_invoice' : 'purchase_invoice';
                        $invoice = FinancialDocument::query()
                            ->where('kind', $requiredKind)
                            ->where(function ($query) use ($invoiceReference): void {
                                $query
                                    ->where('external_number', $invoiceReference)
                                    ->orWhere('number', $invoiceReference);
                            })
                            ->when($party, fn ($query) => $query->where('party_id', $party->id))
                            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid'])
                            ->first();

                        if (! $invoice) {
                            throw new RuntimeException(
                                'Invoice '.$invoiceReference.' could not be matched to an active invoice.'
                            );
                        }

                        $allocated = min($remainingToAllocate, (float) $invoice->balance_due);
                        if ($allocated > 0) {
                            $allocations[] = [
                                'financial_document_id' => $invoice->id,
                                'amount' => number_format($allocated, 4, '.', ''),
                            ];
                            $remainingToAllocate -= $allocated;
                        }

                        if ($remainingToAllocate <= 0.00005) {
                            break;
                        }
                    }

                    $payload = [
                        'direction' => $direction,
                        'party_id' => $party?->id,
                        'government_obligation_id' => null,
                        'department_id' => null,
                        'category' => $category,
                        'amount' => $amount,
                        'currency' => $currency,
                        'movement_date' => $movementDate,
                        'method' => $method,
                        'account_label' => trim((string) ($row['account_label'] ?? '')) ?: null,
                        'branch_label' => null,
                        'cost_center' => null,
                        'reference' => $reference,
                        'check_number' => $method === 'check' ? (trim((string) ($row['check_number'] ?? '')) ?: null) : null,
                        'check_bank' => $method === 'check' ? (trim((string) ($row['check_bank'] ?? '')) ?: null) : null,
                        'check_due_date' => $method === 'check' ? app(FinanceImportSheet::class)->date($row['check_due_date'] ?? null) : null,
                        'check_status' => $method === 'check' ? 'cleared' : null,
                        'notes' => trim((string) ($row['notes'] ?? '')) ?: 'Imported from legacy finance data',
                        'allocations' => $allocations,
                    ];

                    if ($method === 'check' && (! $payload['check_number'] || ! $payload['check_bank'] || ! $payload['check_due_date'])) {
                        throw new RuntimeException('Check imports require check_number, check_bank, and check_due_date.');
                    }

                    $draft = $cash->createDraft($payload, $actorId);
                    $cash->post($draft, $actorId);
                    $created++;
                }, 3);
            } catch (Throwable $exception) {
                $skipped++;
                app(FinanceImportSheet::class)->pushError($errors, $index + 2, $exception->getMessage());
            }
        }

        return compact('created', 'skipped', 'errors');
    }

    public function normalizeMethod(mixed $value): ?string
    {
        $method = strtolower(trim((string) $value));

        return match ($method) {
            'cash' => 'cash',
            'bank', 'bank_transfer', 'transfer' => 'bank_transfer',
            'check', 'cheque' => 'check',
            'card', 'credit_card', 'debit_card' => 'card',
            'electronic', 'electronic_wallet', 'wallet' => 'electronic_wallet',
            'direct_debit' => 'direct_debit',
            'other' => 'other',
            default => null,
        };
    }
}
