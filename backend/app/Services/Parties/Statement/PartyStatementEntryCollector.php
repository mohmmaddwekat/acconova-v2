<?php

namespace App\Services\Parties\Statement;

use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\PartyAdjustment;
use App\Models\PartySettlement;
use Illuminate\Support\Collection;

/**
 * Gathers every statement line of one party from opening balances, invoices,
 * cash movements, settlements and adjustments, then sorts them by date.
 */
final class PartyStatementEntryCollector
{
    private const ACTIVE_DOCUMENT_STATUSES = ['issued', 'partially_paid', 'paid', 'overpaid'];

    public function __construct(private readonly PartyStatementEntries $entries) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function collect(StatementContext $context): Collection
    {
        $entries = collect();

        $this->pushOpeningEntries($entries, $context);
        $this->pushInvoiceEntries($entries, $context, 'customer', 'sale_invoice');
        $this->pushInvoiceEntries($entries, $context, 'supplier', 'purchase_invoice');

        if ($context->canCash) {
            $this->pushCashEntries($entries, $context);
        }

        $this->pushSettlementEntries($entries, $context);
        $this->pushAdjustmentEntries($entries, $context);

        return $entries
            ->sortBy(fn (array $entry): string => $entry['date'].'|'.$entry['sort_key'])
            ->values();
    }

    private function pushOpeningEntries(Collection $entries, StatementContext $context): void
    {
        if ($context->customerOpening && $context->canSales) {
            $entries->push($this->entries->openingEntry($context->customerOpening, 'customer', $context->currency));
        }

        if ($context->supplierOpening && $context->canPurchases) {
            $entries->push($this->entries->openingEntry($context->supplierOpening, 'supplier', $context->currency));
        }
    }

    private function pushInvoiceEntries(Collection $entries, StatementContext $context, string $side, string $kind): void
    {
        if (! $context->canSee($side)) {
            return;
        }

        $cutoff = $context->cutoff($side);

        FinancialDocument::query()
            ->with('lines')
            ->where('party_id', $context->party->id)
            ->where('kind', $kind)
            ->whereIn('status', self::ACTIVE_DOCUMENT_STATUSES)
            ->when($cutoff, fn ($query) => $query->whereDate('issue_date', '>', $cutoff->toDateString()))
            ->whereDate('issue_date', '<=', $context->dateTo->toDateString())
            ->orderBy('issue_date')
            ->orderBy('id')
            ->get()
            ->each(fn (FinancialDocument $document) => $entries->push($this->entries->documentEntry($document, $side)));
    }

    private function pushCashEntries(Collection $entries, StatementContext $context): void
    {
        CashMovement::query()
            ->where('party_id', $context->party->id)
            ->where('status', 'posted')
            ->whereDate('movement_date', '<=', $context->dateTo->toDateString())
            ->where(function ($query): void {
                $query->where('method', '!=', 'check')
                    ->orWhereNull('check_status')
                    ->orWhereNotIn('check_status', ['cancelled']);
            })
            ->withSum('allocations as allocated_total', 'amount')
            ->orderBy('movement_date')
            ->orderBy('id')
            ->get()
            ->each(fn (CashMovement $movement) => $this->pushCashMovement($entries, $context, $movement));
    }

    private function pushCashMovement(Collection $entries, StatementContext $context, CashMovement $movement): void
    {
        $side = $this->entries->movementSide($movement);

        if ($side === null) {
            return;
        }

        $cutoff = $context->cutoff($side);

        if ($cutoff && $movement->movement_date->lte($cutoff)) {
            return;
        }

        $entry = $this->entries->cashEntry($movement, $side);

        if ($movement->method === 'check' && $movement->check_status === 'bounced') {
            // Keep the original and its reversal visible without changing
            // the existing current-status accounting basis of the cash box.
            $entry['status'] = 'bounced';
            $entry['allocated'] = '0.0000';
            $entry['unallocated'] = '0.0000';
            $entries->push($entry, $this->entries->returnedChequeEntry($movement, $entry));

            return;
        }

        $entries->push($entry);
    }

    private function pushSettlementEntries(Collection $entries, StatementContext $context): void
    {
        PartySettlement::query()
            ->where('party_id', $context->party->id)
            ->where('status', PartySettlement::STATUS_POSTED)
            ->whereDate('settlement_date', '<=', $context->dateTo->toDateString())
            ->orderBy('settlement_date')
            ->orderBy('id')
            ->get()
            ->each(function (PartySettlement $settlement) use ($entries, $context): void {
                foreach (['customer', 'supplier'] as $side) {
                    $cutoff = $context->cutoff($side);

                    if (! $context->canSee($side) || ($cutoff && $settlement->settlement_date->lte($cutoff))) {
                        continue;
                    }

                    $entries->push($this->entries->settlementEntry($settlement, $side));
                }
            });
    }

    private function pushAdjustmentEntries(Collection $entries, StatementContext $context): void
    {
        PartyAdjustment::query()
            ->with('document:id,number')
            ->where('party_id', $context->party->id)
            ->where('status', PartyAdjustment::STATUS_POSTED)
            ->whereDate('adjustment_date', '<=', $context->dateTo->toDateString())
            ->orderBy('adjustment_date')
            ->orderBy('id')
            ->get()
            ->each(function (PartyAdjustment $adjustment) use ($entries, $context): void {
                $cutoff = $context->cutoff($adjustment->side);

                if ($context->canSee($adjustment->side) && ! ($cutoff && $adjustment->adjustment_date->lte($cutoff))) {
                    $entries->push($this->entries->adjustmentEntry($adjustment));
                }
            });
    }
}
