<?php

namespace App\Services\Finance\Cash;

use App\Models\CashAllocation;
use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\GovernmentObligation;
use App\Models\Party;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Validation\ValidationException;

/**
 * Allocation of cash movements against open obligations.
 */
class CashMovementAllocations
{
    public function syncAllocations(CashMovement $movement, array $allocations): void
    {
        $movement->allocations()->delete();

        foreach ($allocations as $allocation) {
            if ((float) $allocation['amount'] <= 0) {
                continue;
            }

            CashAllocation::create([
                'cash_movement_id' => $movement->id,
                'financial_document_id' => $allocation['financial_document_id'],
                'amount' => $allocation['amount'],
            ]);
        }

        $movement->load('allocations.document');
        $this->validateAllocations($movement);

        /* Paying invoices makes it a party receipt/payment, whatever category was picked, so the account statement and balance include it. */
        $expected = $movement->direction === 'incoming' ? 'customer_receipt' : 'supplier_payment';

        if (
            $movement->allocations->isNotEmpty()
            && ! in_array($movement->category, [$expected, 'correction', 'refund'], true)
        ) {
            $movement->category = $expected;
            $movement->save();
        }
    }

    public function validateAllocations(CashMovement $movement): void
    {
        $movement->loadMissing('allocations.document');
        $allocated = 0.0;

        foreach ($movement->allocations as $allocation) {
            $document = $allocation->document;

            if (! $document || in_array($document->status, ['draft', 'superseded', 'voided'], true)) {
                throw ValidationException::withMessages([
                    'allocations' => ['Payments can only be allocated to active issued invoices.'],
                ]);
            }

            $requiredKind = $movement->direction === 'incoming'
                ? 'sale_invoice'
                : 'purchase_invoice';

            if ($document->kind !== $requiredKind) {
                throw ValidationException::withMessages([
                    'allocations' => ['Receipt allocations must target sales invoices and outgoing payments must target purchase invoices.'],
                ]);
            }

            if ($document->currency !== $movement->currency) {
                throw ValidationException::withMessages([
                    'allocations' => ['Invoice allocation currency must match the cash movement currency.'],
                ]);
            }

            if ($movement->party_id && (int) $document->party_id !== (int) $movement->party_id) {
                throw ValidationException::withMessages([
                    'allocations' => ['All allocated invoices must belong to the selected counterparty.'],
                ]);
            }

            if (
                ! $movement->corrected_from_id
                && (float) $allocation->amount > (float) $document->balance_due + 0.00005
            ) {
                throw ValidationException::withMessages([
                    'allocations' => ['New cash movements cannot allocate more than the invoice outstanding balance. Keep the extra amount as advance credit.'],
                ]);
            }

            $allocated += (float) $allocation->amount;
        }

        if ($allocated > (float) $movement->amount + 0.00005) {
            throw ValidationException::withMessages([
                'allocations' => ['Allocated invoice amounts cannot exceed the cash movement amount.'],
            ]);
        }

        if ($movement->government_obligation_id && $movement->direction !== 'outgoing') {
            throw ValidationException::withMessages([
                'government_obligation_id' => ['Government obligations can only be linked to outgoing payments.'],
            ]);
        }
    }

    public function refreshLinkedBalances(CashMovement $movement): void
    {
        $movement->loadMissing('allocations');

        $documentIds = $movement->allocations
            ->pluck('financial_document_id')
            ->unique()
            ->values();

        foreach ($documentIds as $documentId) {
            $document = FinancialDocument::query()->find($documentId);

            if ($document) {
                app(FinanceDocumentService::class)->recalculatePaymentState($document);
            }
        }

        if ($movement->government_obligation_id) {
            $this->recalculateObligation((int) $movement->government_obligation_id);
        }
    }

    public function recalculateObligation(int $obligationId): void
    {
        $obligation = GovernmentObligation::query()
            ->lockForUpdate()
            ->findOrFail($obligationId);

        $paid = (float) CashMovement::query()
            ->where('government_obligation_id', $obligation->id)
            ->where('direction', 'outgoing')
            ->where('status', 'posted')
            ->where(function ($query): void {
                $query
                    ->where('method', '!=', 'check')
                    ->orWhereNull('check_status')
                    ->orWhereNotIn('check_status', ['bounced', 'cancelled']);
            })
            ->sum('amount');

        $amount = (float) $obligation->amount;
        $balance = max($amount - $paid, 0);

        $obligation->paid_total = number_format($paid, 4, '.', '');
        $obligation->balance_due = number_format($balance, 4, '.', '');
        $obligation->status = $paid <= 0
            ? 'open'
            : ($paid < $amount ? 'partial' : 'paid');
        $obligation->save();
    }
}
