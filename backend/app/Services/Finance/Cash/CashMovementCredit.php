<?php

namespace App\Services\Finance\Cash;

use App\Models\CashAllocation;
use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\Party;
use App\Services\Finance\FinanceAuditService;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies available party credit to open obligations.
 */
class CashMovementCredit
{
    public function applyAvailableCredit(
        CashMovement $movement,
        FinancialDocument $document,
        string $amount,
        int $actorId,
    ): CashMovement {
        return DB::transaction(function () use ($movement, $document, $amount, $actorId): CashMovement {
            $lockedMovement = CashMovement::query()
                ->lockForUpdate()
                ->findOrFail($movement->id);

            $lockedDocument = FinancialDocument::query()
                ->lockForUpdate()
                ->findOrFail($document->id);

            $allocations = CashAllocation::query()
                ->where('cash_movement_id', $lockedMovement->id)
                ->lockForUpdate()
                ->get();

            if ($lockedMovement->status !== 'posted' || $lockedMovement->reversal_of_id !== null) {
                throw ValidationException::withMessages([
                    'movement_id' => ['Only an active posted cash movement can provide advance credit.'],
                ]);
            }

            if (
                $lockedMovement->method === 'check'
                && in_array($lockedMovement->check_status, ['bounced', 'cancelled'], true)
            ) {
                throw ValidationException::withMessages([
                    'movement_id' => ['A bounced or cancelled check cannot be used as credit.'],
                ]);
            }

            if (! in_array($lockedDocument->status, ['issued', 'partially_paid'], true)) {
                throw ValidationException::withMessages([
                    'document' => ['Advance credit can only be applied to an open issued invoice.'],
                ]);
            }

            $requiredDirection = $lockedDocument->isSale() ? 'incoming' : 'outgoing';
            $requiredCategory = $lockedDocument->isSale() ? 'customer_receipt' : 'supplier_payment';

            if (
                $lockedMovement->direction !== $requiredDirection
                || $lockedMovement->category !== $requiredCategory
            ) {
                throw ValidationException::withMessages([
                    'movement_id' => ['The selected advance does not match this invoice type.'],
                ]);
            }

            if (
                ! $lockedDocument->party_id
                || (int) $lockedMovement->party_id !== (int) $lockedDocument->party_id
            ) {
                throw ValidationException::withMessages([
                    'movement_id' => ['The advance must belong to the same customer or supplier as the invoice.'],
                ]);
            }

            if ($lockedMovement->currency !== $lockedDocument->currency) {
                throw ValidationException::withMessages([
                    'movement_id' => ['The advance currency must match the invoice currency.'],
                ]);
            }

            $requested = round((float) $amount, 4);
            $allocated = (float) $allocations->sum(fn (CashAllocation $allocation): float => (float) $allocation->amount);
            $available = max((float) $lockedMovement->amount - $allocated, 0);
            $outstanding = max((float) $lockedDocument->balance_due, 0);

            if ($requested <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Enter a credit amount greater than zero.'],
                ]);
            }

            if ($requested > $available + 0.00005) {
                throw ValidationException::withMessages([
                    'amount' => ['The requested amount exceeds the available advance credit.'],
                ]);
            }

            if ($requested > $outstanding + 0.00005) {
                throw ValidationException::withMessages([
                    'amount' => ['Advance credit cannot exceed the invoice outstanding balance.'],
                ]);
            }

            $before = $this->snapshot($lockedMovement);
            $existing = $allocations->firstWhere('financial_document_id', $lockedDocument->id);

            if ($existing) {
                $existing->amount = number_format(
                    (float) $existing->amount + $requested,
                    4,
                    '.',
                    '',
                );
                $existing->save();
            } else {
                CashAllocation::create([
                    'cash_movement_id' => $lockedMovement->id,
                    'financial_document_id' => $lockedDocument->id,
                    'amount' => number_format($requested, 4, '.', ''),
                ]);
            }

            app(FinanceDocumentService::class)->recalculatePaymentState($lockedDocument);
            $lockedMovement->load('allocations');

            $reason = sprintf(
                'Applied advance credit %s to invoice %s.',
                number_format($requested, 4, '.', ''),
                $lockedDocument->number,
            );

            app(FinanceAuditService::class)->record(
                $lockedMovement,
                'advance_credit_applied',
                $actorId,
                $reason,
                $before,
                $this->snapshot($lockedMovement),
            );

            app(FinanceAuditService::class)->record(
                $lockedDocument,
                'advance_credit_applied',
                $actorId,
                $reason,
                [
                    'balance_due' => number_format($outstanding, 4, '.', ''),
                ],
                [
                    'cash_movement_id' => $lockedMovement->id,
                    'amount' => number_format($requested, 4, '.', ''),
                    'balance_due' => $lockedDocument->fresh()->balance_due,
                ],
            );

            return $lockedMovement->fresh($this->relations());
        }, 3);
    }

    /** @return array<int, string> */
    public function relations(): array
    {
        return [
            'party.roles',
            'governmentObligation.taxRule',
            'department',
            'allocations.document.party',
        ];
    }

    /** @return array<string, mixed> */
    public function snapshot(CashMovement $movement): array
    {
        $movement->loadMissing('allocations');

        return [
            'id' => $movement->id,
            'number' => $movement->number,
            'status' => $movement->status,
            'direction' => $movement->direction,
            'category' => $movement->category,
            'amount' => $movement->amount,
            'currency' => $movement->currency,
            'movement_date' => $movement->movement_date?->format('Y-m-d'),
            'method' => $movement->method,
            'reference' => $movement->reference,
            'check_status' => $movement->check_status,
            'allocations' => $movement->allocations->map(fn ($allocation) => [
                'financial_document_id' => $allocation->financial_document_id,
                'amount' => $allocation->amount,
            ])->all(),
        ];
    }

    public function message(string $arabic, string $english): string
    {
        return app(CashMovementCheques::class)->message($arabic, $english);
    }
}
