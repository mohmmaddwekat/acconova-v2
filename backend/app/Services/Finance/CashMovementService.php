<?php

namespace App\Services\Finance;

use App\Exceptions\SafeValidationException;
use App\Models\CashAllocation;
use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\Party;
use App\Services\Finance\Cash\CashMovementAllocations;
use App\Services\Finance\Cash\CashMovementCheckActions;
use App\Services\Finance\Cash\CashMovementCheques;
use App\Services\Finance\Cash\CashMovementCredit;
use App\Services\Finance\Cash\CashMovementGuards;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashMovementService
{
    public function __construct(
        private readonly FinanceNumberService $numbers,
        private readonly FinanceAuditService $audit,
        private readonly FinanceDocumentService $documents,
        private readonly AccountingPeriodService $periods,
    ) {}

    public function createDraft(array $data, int $actorId): CashMovement
    {
        return DB::transaction(function () use ($data, $actorId): CashMovement {
            app(CashMovementGuards::class)->assertReferences($data);
            $data = app(CashMovementCheques::class)->applyEndorsedCheque($data);
            app(CashMovementCheques::class)->assertUniqueCheque(
                (string) $data['direction'],
                $data['method'] ?? null,
                $data['check_number'] ?? null,
                $data['check_bank'] ?? null,
                null,
                isset($data['party_id']) ? (int) $data['party_id'] : null,
                $data['check_due_date'] ?? null,
            );

            $movement = CashMovement::create([
                ...$this->payload($data),
                'number' => $this->numbers->next(
                    $data['direction'] === 'incoming' ? 'cash_receipts' : 'cash_payments',
                    $data['direction'] === 'incoming'
                        ? (string) (app(TenantContext::class)->organization()->preferences['receipt_prefix'] ?? 'RCV')
                        : (string) (app(TenantContext::class)->organization()->preferences['payment_prefix'] ?? 'PAY'),
                ),
                'status' => 'draft',
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);

            app(CashMovementAllocations::class)->syncAllocations($movement, $data['allocations'] ?? []);
            $this->audit->record(
                $movement,
                'draft_created',
                $actorId,
                null,
                null,
                $this->snapshot($movement),
            );

            return $movement->fresh($this->relations());
        }, 3);
    }

    public function updateDraft(CashMovement $movement, array $data, int $actorId): CashMovement
    {
        return DB::transaction(function () use ($movement, $data, $actorId): CashMovement {
            $locked = CashMovement::query()->lockForUpdate()->findOrFail($movement->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => ['Posted cash movements are immutable. Start a correction instead.'],
                ]);
            }

            $before = $this->snapshot($locked);
            $direction = $locked->direction;

            $data['direction'] = $direction;
            app(CashMovementGuards::class)->assertReferences($data);
            $data = app(CashMovementCheques::class)->applyEndorsedCheque($data, $locked);
            app(CashMovementCheques::class)->assertUniqueCheque(
                $direction,
                $data['method'] ?? null,
                $data['check_number'] ?? null,
                $data['check_bank'] ?? null,
                $locked,
                isset($data['party_id']) ? (int) $data['party_id'] : null,
                $data['check_due_date'] ?? null,
            );

            $locked->fill([
                ...$this->payload([
                    ...$data,
                    'direction' => $direction,
                ]),
                'direction' => $direction,
                'updated_by' => $actorId,
            ]);
            $locked->save();

            app(CashMovementAllocations::class)->syncAllocations($locked, $data['allocations'] ?? []);

            $this->audit->record(
                $locked,
                'draft_updated',
                $actorId,
                null,
                $before,
                $this->snapshot($locked),
            );

            return $locked->fresh($this->relations());
        }, 3);
    }

    public function post(CashMovement $movement, int $actorId): CashMovement
    {
        return DB::transaction(function () use ($movement, $actorId): CashMovement {
            $locked = CashMovement::query()
                ->with('allocations')
                ->lockForUpdate()
                ->findOrFail($movement->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => ['Only draft cash movements can be posted.'],
                ]);
            }

            $this->periods->assertOpen($locked->movement_date);

            if ($locked->method === 'check' && $locked->direction === 'outgoing' && ($endorsedId = $locked->method_details['endorsed_movement_id'] ?? null)) {
                $endorsed = CashMovement::query()->where('method', 'check')->where('direction', 'incoming')->where('status', 'posted')->whereNull('reversal_of_id')->lockForUpdate()->find($endorsedId);
                if (! $endorsed || in_array($endorsed->check_status, ['bounced', 'cancelled'], true)) {
                    throw SafeValidationException::forField('method_details.endorsed_movement_id', 'cheque_return_unavailable');
                }
            }

            app(CashMovementAllocations::class)->validateAllocations($locked);

            app(CashMovementCheques::class)->assertUniqueCheque(
                $locked->direction,
                $locked->method,
                $locked->check_number,
                $locked->check_bank,
                $locked,
                $locked->party_id ? (int) $locked->party_id : null,
                $locked->check_due_date?->format('Y-m-d'),
            );

            if (! $locked->corrected_from_id && ! $locked->reversal_of_id) {
                $sameDay = $this->sameDayCashMovement($locked);

                if ($sameDay) {
                    $this->mergeIntoSameDay($locked, $sameDay);
                }
            }

            $source = null;

            if ($locked->corrected_from_id) {
                $source = CashMovement::query()
                    ->with('allocations')
                    ->lockForUpdate()
                    ->findOrFail($locked->corrected_from_id);

                if ($source->status !== 'posted') {
                    throw ValidationException::withMessages([
                        'correction' => ['The source cash movement can no longer be corrected.'],
                    ]);
                }

                if ($source->direction !== $locked->direction) {
                    throw ValidationException::withMessages([
                        'direction' => ['A correction must keep the original cash direction.'],
                    ]);
                }

                $sourceBefore = $this->snapshot($source);

                $reversal = $this->createReversal(
                    $source,
                    $locked->correction_reason ?: 'Corrected cash movement',
                    $actorId,
                    'Correction reversal of ',
                );

                $source->status = 'reversed';
                $source->correction_reason = $locked->correction_reason;
                $source->updated_by = $actorId;
                $source->save();

                app(CashMovementAllocations::class)->refreshLinkedBalances($source);

                $this->audit->record(
                    $source,
                    'correction_superseded',
                    $actorId,
                    $locked->correction_reason,
                    $sourceBefore,
                    [
                        'replacement_movement_id' => $locked->id,
                        'reversal_movement_id' => $reversal->id,
                    ],
                );

                $this->audit->record(
                    $reversal,
                    'reversal_created',
                    $actorId,
                    $locked->correction_reason,
                    null,
                    $this->snapshot($reversal),
                );
            }

            app(CashMovementGuards::class)->assertDepartmentSpendingLimit(
                $locked,
            );

            $before = $this->snapshot($locked);
            $locked->status = 'posted';
            $locked->posted_at = now();
            $locked->updated_by = $actorId;
            $locked->save();

            app(CashMovementAllocations::class)->refreshLinkedBalances($locked);

            $this->audit->record(
                $locked,
                $source ? 'correction_posted' : 'posted',
                $actorId,
                $locked->correction_reason,
                $before,
                $this->snapshot($locked),
            );

            return $locked->fresh($this->relations());
        }, 3);
    }

    public function reverse(CashMovement $movement, string $reason, int $actorId): CashMovement
    {
        return DB::transaction(function () use ($movement, $reason, $actorId): CashMovement {
            $locked = CashMovement::query()
                ->with('allocations')
                ->lockForUpdate()
                ->findOrFail($movement->id);

            if ($locked->status !== 'posted') {
                throw ValidationException::withMessages([
                    'status' => ['Only posted cash movements can be reversed.'],
                ]);
            }

            $this->periods->assertOpen($locked->movement_date);

            $before = $this->snapshot($locked);

            $reversal = $this->createReversal(
                $locked,
                $reason,
                $actorId,
            );

            $locked->status = 'reversed';
            $locked->correction_reason = $reason;
            $locked->updated_by = $actorId;
            $locked->save();

            app(CashMovementAllocations::class)->refreshLinkedBalances($locked);

            $this->audit->record(
                $locked,
                'reversed',
                $actorId,
                $reason,
                $before,
                $this->snapshot($locked),
            );

            $this->audit->record(
                $reversal,
                'reversal_created',
                $actorId,
                $reason,
                null,
                $this->snapshot($reversal),
            );

            return $reversal->fresh($this->relations());
        }, 3);
    }

    public function startCorrection(CashMovement $movement, string $reason, int $actorId): CashMovement
    {
        return DB::transaction(function () use ($movement, $reason, $actorId): CashMovement {
            $locked = CashMovement::query()
                ->with('allocations')
                ->lockForUpdate()
                ->findOrFail($movement->id);

            if ($locked->status !== 'posted') {
                throw ValidationException::withMessages([
                    'status' => ['Only posted cash movements can be corrected.'],
                ]);
            }

            $existing = CashMovement::query()
                ->where('corrected_from_id', $locked->id)
                ->where('status', 'draft')
                ->first();

            if ($existing) {
                return $existing->fresh($this->relations());
            }

            $before = $this->snapshot($locked);

            $replacement = CashMovement::create([
                'party_id' => $locked->party_id,
                'government_obligation_id' => $locked->government_obligation_id,
                'department_id' => $locked->department_id,
                'corrected_from_id' => $locked->id,
                'number' => $this->numbers->next(
                    $locked->direction === 'incoming' ? 'cash_receipts' : 'cash_payments',
                    $locked->direction === 'incoming'
                        ? (string) (app(TenantContext::class)->organization()->preferences['receipt_prefix'] ?? 'RCV')
                        : (string) (app(TenantContext::class)->organization()->preferences['payment_prefix'] ?? 'PAY'),
                ),
                'direction' => $locked->direction,
                'status' => 'draft',
                'category' => $locked->category,
                'amount' => $locked->amount,
                'currency' => $locked->currency,
                'movement_date' => $locked->movement_date?->format('Y-m-d') ?? now()->toDateString(),
                'method' => $locked->method,
                'account_label' => $locked->account_label,
                'branch_label' => $locked->branch_label,
                'cost_center' => $locked->cost_center,
                'reference' => $locked->reference,
                'check_number' => $locked->check_number,
                'check_bank' => $locked->check_bank,
                'check_due_date' => $locked->check_due_date?->format('Y-m-d'),
                'check_status' => $locked->check_status,
                'method_details' => $locked->method_details,
                'notes' => $locked->notes,
                'correction_reason' => $reason,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);

            foreach ($locked->allocations as $allocation) {
                CashAllocation::create([
                    'cash_movement_id' => $replacement->id,
                    'financial_document_id' => $allocation->financial_document_id,
                    'amount' => $allocation->amount,
                ]);
            }

            $this->audit->record(
                $locked,
                'correction_started',
                $actorId,
                $reason,
                $before,
                ['replacement_movement_id' => $replacement->id],
            );

            return $replacement->fresh($this->relations());
        }, 3);
    }

    public function applyAvailableCredit(
        CashMovement $movement,
        FinancialDocument $document,
        string $amount,
        int $actorId,
    ): CashMovement {
        return app(CashMovementCredit::class)->applyAvailableCredit($movement, $document, $amount, $actorId);
    }

    /**
     * Return the original cheque, not a second cash movement. Only explicit
     * endorsement links are trusted; matching numbers alone are not proof.
     */
    public function returnCheque(int $id, string $date, ?string $reason, int $actorId, bool $correctReturn = false): CashMovement
    {
        return app(CashMovementCheckActions::class)->returnCheque($id, $date, $reason, $actorId, $correctReturn);
    }

    public function updateCheckStatus(
        CashMovement $movement,
        string $status,
        int $actorId,
    ): CashMovement {
        return app(CashMovementCheckActions::class)->updateCheckStatus($movement, $status, $actorId);
    }

    private function createReversal(
        CashMovement $source,
        string $reason,
        int $actorId,
        string $referencePrefix = 'Reversal of ',
    ): CashMovement {
        return CashMovement::create([
            'party_id' => $source->party_id,
            'government_obligation_id' => null,
            'department_id' => $source->department_id,
            'reversal_of_id' => $source->id,
            'number' => $this->numbers->next('cash_reversals', 'REV'),
            'direction' => $source->direction === 'incoming' ? 'outgoing' : 'incoming',
            'status' => 'posted',
            'category' => 'correction',
            'amount' => $source->amount,
            'currency' => $source->currency,
            'movement_date' => now()->toDateString(),
            'method' => $source->method,
            'account_label' => $source->account_label,
            'branch_label' => $source->branch_label,
            'cost_center' => $source->cost_center,
            'reference' => $referencePrefix.$source->number,
            'method_details' => $source->method_details,
            'notes' => $reason,
            'correction_reason' => $reason,
            'posted_at' => now(),
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);
    }

    /**
     * Received cheques still held by the business that can be endorsed to a payee:
     * posted, pending incoming cheques not already used by a live outgoing cheque movement.
     *
     * @return Collection<int, CashMovement>
     */
    public function chequesOnHand(?int $excludeMovementId = null): Collection
    {
        return app(CashMovementCheques::class)->chequesOnHand($excludeMovementId);
    }

    /**
     * Find a posted cash receipt or payment for the same party, day and direction.
     */
    private function sameDayCashMovement(CashMovement $movement): ?CashMovement
    {
        if (
            $movement->method !== 'cash'
            || ! $movement->party_id
            || $movement->government_obligation_id
            || ! in_array($movement->category, ['customer_receipt', 'supplier_payment'], true)
        ) {
            return null;
        }

        return CashMovement::query()
            ->with('allocations')
            ->where('id', '!=', $movement->id)
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->whereNull('government_obligation_id')
            ->where('method', 'cash')
            ->where('direction', $movement->direction)
            ->where('category', $movement->category)
            ->where('party_id', $movement->party_id)
            ->where('currency', $movement->currency)
            ->where('department_id', $movement->department_id)
            ->whereDate('movement_date', $movement->movement_date->format('Y-m-d'))
            ->lockForUpdate()
            ->first();
    }

    /**
     * Turn a new same-day cash movement into a correction of the existing one
     * carrying the combined amount, so the day keeps one cash entry per party
     * while the earlier entry stays in the audit trail as reversed.
     */
    private function mergeIntoSameDay(CashMovement $movement, CashMovement $existing): void
    {
        $combined = [];

        foreach ([$existing->allocations, $movement->allocations] as $allocations) {
            foreach ($allocations as $allocation) {
                $id = (int) $allocation->financial_document_id;
                $combined[$id] = ($combined[$id] ?? 0) + (float) $allocation->amount;
            }
        }

        $movement->corrected_from_id = $existing->id;
        $movement->amount = number_format((float) $existing->amount + (float) $movement->amount, 4, '.', '');
        $movement->correction_reason = $this->message(
            'دمج دفعة نقدية لنفس الطرف بنفس اليوم مع '.$existing->number,
            'Merged same-day cash for the same party with '.$existing->number,
        );
        $movement->notes = trim(implode(' | ', array_filter([$existing->notes, $movement->notes])));
        $movement->save();

        $movement->allocations()->delete();

        foreach ($combined as $documentId => $amount) {
            CashAllocation::create([
                'cash_movement_id' => $movement->id,
                'financial_document_id' => $documentId,
                'amount' => number_format($amount, 4, '.', ''),
            ]);
        }

        $movement->unsetRelation('allocations');
        app(CashMovementAllocations::class)->validateAllocations($movement);
    }

    private function message(string $arabic, string $english): string
    {
        return app(CashMovementCredit::class)->message($arabic, $english);
    }

    /** @return array<string, mixed> */
    private function payload(array $data): array
    {
        $method = $data['method'];
        $check = $method === 'check';

        return [
            'party_id' => $data['party_id'] ?? null,
            'government_obligation_id' => $data['government_obligation_id'] ?? null,
            'department_id' => $data['department_id'] ?? null,
            'direction' => $data['direction'],
            'category' => $data['category'],
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'movement_date' => $data['movement_date'],
            'method' => $method,
            'account_label' => $data['account_label'] ?? null,
            'branch_label' => $data['branch_label'] ?? null,
            'cost_center' => $data['cost_center'] ?? null,
            'reference' => $data['reference'] ?? null,
            ...(array_key_exists('is_misc_sale', $data) ? ['is_misc_sale' => (bool) $data['is_misc_sale']] : []),
            'check_number' => $check ? ($data['check_number'] ?? null) : null,
            'check_bank' => $check ? ($data['check_bank'] ?? null) : null,
            'check_due_date' => $check ? ($data['check_due_date'] ?? null) : null,
            'check_status' => $check ? ($data['check_status'] ?? 'pending') : null,
            'method_details' => $data['method_details'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /** @return array<int, string> */
    private function relations(): array
    {
        return app(CashMovementCredit::class)->relations();
    }

    /** @return array<string, mixed> */
    private function snapshot(CashMovement $movement): array
    {
        return app(CashMovementCredit::class)->snapshot($movement);
    }
}
