<?php

namespace App\Services\Parties\Statement;

use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Party;
use App\Models\PartyAdjustment;
use App\Models\PartyOpeningBalance;
use App\Models\PartySettlement;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds the individual statement lines of a party account: opening balances, documents, settlements, adjustments, cash and returned cheques.
 */
class PartyStatementEntries
{
    public function openingEntry(
        PartyOpeningBalance $opening,
        string $side,
        string $currency,
    ): array {
        return [
            'id' => 'opening-'
                .$side
                .'-'
                .$opening->id,
            'source_id' => $opening->id,
            'side' => $side,
            'type' => 'opening_balance',
            'date' => $opening
                ->as_of_date
                ->format(
                    'Y-m-d',
                ),
            'reference' => $side === 'customer'
                    ? 'OPEN-CUSTOMER'
                    : 'OPEN-SUPPLIER',
            'description' => $opening->notes
                ?: (
                    $side
                    === 'customer'
                        ? 'Customer carried balance'
                        : 'Supplier carried balance'
                ),
            'amount' => number_format(
                abs(
                    (float) $opening
                        ->amount,
                ),
                4,
                '.',
                '',
            ),
            'currency' => $currency,
            'effect_customer' => $side === 'customer'
                    ? (float) $opening
                        ->amount
                    : 0.0,
            'effect_supplier' => $side === 'supplier'
                    ? (float) $opening
                        ->amount
                    : 0.0,
            'url' => null,
            'status' => 'opening',
            'method' => null,
            'sort_key' => '0-'
                .str_pad(
                    (string) $opening->id,
                    12,
                    '0',
                    STR_PAD_LEFT,
                ),
        ];
    }

    /**
     * Put the balance that existed before the selected period on the first line
     * of the statement, so the running balance can be followed from the top.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function withCarriedForward(
        Collection $rows,
        float $openingBalance,
        Carbon $dateFrom,
        string $scope,
        string $currency,
    ): Collection {
        if (abs($openingBalance) < 0.00005) {
            return $rows;
        }

        return $rows->prepend([
            'id' => 'carried-forward',
            'source_id' => 0,
            'side' => $scope === 'supplier' ? 'supplier' : 'customer',
            'type' => 'opening_balance',
            'date' => $dateFrom->format('Y-m-d'),
            'reference' => '',
            'description' => 'Balance brought forward',
            'amount' => number_format(abs($openingBalance), 4, '.', ''),
            'currency' => $currency,
            'debit' => number_format(max($openingBalance, 0), 4, '.', ''),
            'credit' => number_format(max(-$openingBalance, 0), 4, '.', ''),
            'balance' => number_format($openingBalance, 4, '.', ''),
            'url' => null,
            'status' => 'posted',
            'method' => null,
        ])->values();
    }

    public function documentEntry(
        FinancialDocument $document,
        string $side,
    ): array {
        return [
            'id' => 'document-'
                .$document->id,
            'source_id' => $document->id,
            'side' => $side,
            'type' => 'invoice',
            'date' => $document
                ->issue_date
                ->format(
                    'Y-m-d',
                ),
            'reference' => $document->number,
            'description' => $side === 'customer'
                    ? 'Sales invoice'
                    : 'Purchase invoice',
            'items' => $document->lines
                ->map(fn (FinancialDocumentLine $line): array => [
                    'description' => $line->description,
                    'quantity' => (string) $line->quantity,
                    'unit_price' => (string) $line->unit_price,
                    'line_subtotal' => (string) $line->line_subtotal,
                    'discount_percent' => (string) $line->discount_percent,
                    'line_discount' => (string) $line->line_discount,
                    'line_total' => (string) $line->line_total,
                ])
                ->values()
                ->all(),
            'amount' => $document->total,
            'balance_due' => $document->balance_due,
            'currency' => $document->currency,
            'effect_customer' => $side === 'customer'
                    ? (float) $document
                        ->total
                    : 0.0,
            'effect_supplier' => $side === 'supplier'
                    ? (float) $document
                        ->total
                    : 0.0,
            'url' => $side === 'customer'
                    ? '/app/invoices/sales/'
                        .$document->id
                    : '/app/invoices/purchases/'
                        .$document->id,
            'status' => $document->status,
            'method' => null,
            'sort_key' => '1-'
                .str_pad(
                    (string) $document->id,
                    12,
                    '0',
                    STR_PAD_LEFT,
                ),
        ];
    }

    /**
     * One side's half of an approved settlement, shown as a payment-like line.
     *
     * @return array<string, mixed>
     */
    public function settlementEntry(PartySettlement $settlement, string $side): array
    {
        $amount = (float) $settlement->amount;

        return [
            'id' => 'settlement-'.$settlement->id.'-'.$side,
            'source_id' => $settlement->id,
            'side' => $side,
            'type' => 'settlement',
            'date' => $settlement->settlement_date->format('Y-m-d'),
            'reference' => $settlement->agreement_reference,
            'description' => 'Agreed settlement against the '.($side === 'customer' ? 'supplier' : 'customer').' account',
            'amount' => $settlement->amount,
            'currency' => $settlement->currency,
            'effect_customer' => $side === 'customer' ? -$amount : 0.0,
            'effect_supplier' => $side === 'supplier' ? -$amount : 0.0,
            'url' => null,
            'status' => $settlement->status,
            'method' => 'settlement',
            'sort_key' => '3-'.str_pad((string) $settlement->id, 12, '0', STR_PAD_LEFT),
        ];
    }

    /**
     * A posted difference entry ("قيد فروقات"); it moves only its own side.
     *
     * @return array<string, mixed>
     */
    public function adjustmentEntry(PartyAdjustment $adjustment): array
    {
        return [
            'id' => 'adjustment-'.$adjustment->id,
            'source_id' => $adjustment->id,
            'side' => $adjustment->side,
            'type' => 'adjustment',
            'date' => $adjustment->adjustment_date->format('Y-m-d'),
            'reference' => $adjustment->number,
            'description' => $adjustment->document
                ? $adjustment->reason.' — '.$adjustment->document->number
                : $adjustment->reason,
            'amount' => $adjustment->amount,
            'currency' => $adjustment->currency,
            'effect_customer' => $adjustment->customerEffect(),
            'effect_supplier' => $adjustment->supplierEffect(),
            'url' => null,
            'status' => $adjustment->status,
            'method' => null,
            'editable' => $adjustment->status === PartyAdjustment::STATUS_POSTED && $adjustment->offset_group === null,
            'offset_group' => $adjustment->offset_group,
            'document_number' => $adjustment->document?->number,
            'adjustment_reason' => $adjustment->reason,
            'adjustment_notes' => $adjustment->notes,
            'sort_key' => '4-'.str_pad((string) $adjustment->id, 12, '0', STR_PAD_LEFT),
        ];
    }

    public function cashEntry(
        CashMovement $movement,
        string $side,
    ): array {
        $customerEffect =
            $side === 'customer'
                ? (
                    $movement->direction
                    === 'incoming'
                        ? -(
                            (float) $movement
                                ->amount
                        )
                        : (float) $movement
                            ->amount
                )
                : 0.0;

        $supplierEffect =
            $side === 'supplier'
                ? (
                    $movement->direction
                    === 'outgoing'
                        ? -(
                            (float) $movement
                                ->amount
                        )
                        : (float) $movement
                            ->amount
                )
                : 0.0;

        return [
            'id' => 'cash-'
                .$movement->id,
            'source_id' => $movement->id,
            'side' => $side,
            'type' => 'cash',
            'date' => $movement
                ->movement_date
                ->format(
                    'Y-m-d',
                ),
            'reference' => $movement->number,
            'description' => $movement->reference
                ?: $movement->category,
            'amount' => $movement->amount,
            'currency' => $movement->currency,
            'effect_customer' => $customerEffect,
            'effect_supplier' => $supplierEffect,
            'url' => $movement->direction
                    === 'incoming'
                    ? '/app/receipts/'
                        .$movement->id
                    : '/app/payments/'
                        .$movement->id,
            'status' => $movement->status,
            'method' => $movement->method,
            'check_number' => $movement->check_number,
            'check_status' => $movement->check_status,
            'allocated' => number_format(
                (float) (
                    $movement
                        ->allocated_total
                    ?? 0
                ),
                4,
                '.',
                '',
            ),
            'unallocated' => number_format(
                max(
                    (float) $movement
                        ->amount
                    - (float) (
                        $movement
                            ->allocated_total
                        ?? 0
                    ),
                    0,
                ),
                4,
                '.',
                '',
            ),
            'sort_key' => '2-'
                .str_pad(
                    (string) $movement->id,
                    12,
                    '0',
                    STR_PAD_LEFT,
                ),
        ];
    }

    /** @param array<string, mixed> $original */
    public function returnedChequeEntry(CashMovement $movement, array $original): array
    {
        return [
            ...$original,
            'id' => 'cheque-return-'.$movement->id,
            'type' => 'cheque_return',
            'description' => 'Returned cheque',
            'status' => 'bounced',
            'effect_customer' => -$original['effect_customer'],
            'effect_supplier' => -$original['effect_supplier'],
            'returned_on' => $movement->check_returned_on?->toDateString(),
            'return_reason' => $movement->check_return_reason,
            'allocated' => '0.0000',
            'unallocated' => '0.0000',
            'sort_key' => $original['sort_key'].'-return',
        ];
    }

    public function movementSide(
        CashMovement $movement,
    ): ?string {
        if (
            $movement->category
            === 'customer_receipt'
        ) {
            return 'customer';
        }

        if (
            $movement->category
            === 'supplier_payment'
        ) {
            return 'supplier';
        }

        if (
            $movement->category
            === 'refund'
        ) {
            return $movement->direction
                === 'outgoing'
                    ? 'customer'
                    : 'supplier';
        }

        return null;
    }

    /**
     * A balanced invoice offset is one non-cash event in the combined statement.
     * Keep raw entries for side positions and preserve unmatched entries (for example,
     * when permissions or different opening-balance cutoffs hide one side).
     */
    public function collapseOffsetRows(Collection $entries): Collection
    {
        $keyFor = static fn (array $entry): string => $entry['offset_group'].'|'.$entry['date'].'|'.$entry['currency'];
        $groups = $entries->filter(fn (array $entry): bool => ! empty($entry['offset_group']))->groupBy($keyFor);
        $merged = [];

        foreach ($groups as $key => $group) {
            $customer = round((float) $group->sum('effect_customer'), 4);
            $supplier = round((float) $group->sum('effect_supplier'), 4);
            if ($customer >= 0 || abs($customer - $supplier) > 0.00005) {
                continue;
            }

            $first = $group->first();
            $merged[$key] = [
                ...$first,
                'id' => 'offset-'.$key,
                'side' => 'both',
                'type' => 'offset',
                'reference' => $group->pluck('reference')->implode(' / '),
                'description' => $group->pluck('document_number')->filter()->unique()->implode(' / '),
                'offset_sale_numbers' => $group->where('side', 'customer')->pluck('document_number')->filter()->unique()->values()->all(),
                'offset_purchase_numbers' => $group->where('side', 'supplier')->pluck('document_number')->filter()->unique()->values()->all(),
                'amount' => number_format(-$customer, 4, '.', ''),
                'effect_customer' => $customer,
                'effect_supplier' => $supplier,
                'editable' => false,
            ];
        }

        return $entries->map(function (array $entry) use ($keyFor, &$merged): ?array {
            if (empty($entry['offset_group'])) {
                return $entry;
            }

            $key = $keyFor($entry);
            if (! array_key_exists($key, $merged)) {
                return $entry;
            }

            $row = $merged[$key];
            $merged[$key] = null;

            return $row;
        })->filter()->values();
    }

    public function scopeEffect(
        array $entry,
        string $scope,
    ): float {
        $customer =
            (float) (
                $entry[
                    'effect_customer'
                ]
                ?? 0
            );

        $supplier =
            (float) (
                $entry[
                    'effect_supplier'
                ]
                ?? 0
            );

        return match ($scope) {
            'customer' => $customer,
            'supplier' => $supplier,
            default => $customer
                - $supplier,
        };
    }

    public function positionAt(
        Collection $entries,
        Carbon $date,
        string $scope,
    ): float {
        return (float) $entries
            ->filter(
                fn (
                    array $entry,
                ): bool => Carbon::parse(
                    $entry['date'],
                )->lte($date),
            )
            ->sum(
                fn (
                    array $entry,
                ): float => $this->scopeEffect(
                    $entry,
                    $scope,
                ),
            );
    }
}
