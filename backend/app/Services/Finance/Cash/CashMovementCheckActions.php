<?php

namespace App\Services\Finance\Cash;

use App\Exceptions\SafeValidationException;
use App\Models\CashMovement;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FinanceAuditService;
use App\Services\Finance\LedgerPostingService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cheque returns and status changes.
 */
class CashMovementCheckActions
{
    /**
     * Return the original cheque, not a second cash movement. Only explicit
     * endorsement links are trusted; matching numbers alone are not proof.
     */
    public function returnCheque(int $id, string $date, ?string $reason, int $actorId, bool $correctReturn = false): CashMovement
    {
        return DB::transaction(function () use ($id, $date, $reason, $actorId, $correctReturn): CashMovement {
            DB::table('organizations')->where('id', app(TenantContext::class)->id())->lockForUpdate()->first();
            $original = CashMovement::query()->where('method', 'check')->where('status', 'posted')->whereNull('reversal_of_id')->lockForUpdate()->find($id);
            if (! $original || ($correctReturn ? $original->check_status !== 'bounced' : in_array($original->check_status, ['bounced', 'cancelled'], true))) {
                throw SafeValidationException::forField('movement', 'cheque_return_unavailable');
            }

            $receiptId = $original->direction === 'incoming'
                ? $original->id
                : (int) ($original->method_details['endorsed_movement_id'] ?? 0);
            $affected = collect([$original]);
            if ($receiptId) {
                $receipt = CashMovement::query()->where('method', 'check')->where('direction', 'incoming')->where('status', 'posted')->whereNull('reversal_of_id')->lockForUpdate()->find($receiptId);
                if (! $receipt) {
                    throw SafeValidationException::forField('movement', 'cheque_return_link_conflict');
                }

                if ($receipt->id !== $original->id) {
                    $affected->push($receipt);
                }

                $payments = CashMovement::query()->where('method', 'check')->where('direction', 'outgoing')->where('status', 'posted')->whereNull('reversal_of_id')
                    ->where('method_details->endorsed_movement_id', $receiptId)->lockForUpdate()->get();
                $affected = $affected->concat($payments)->unique('id')->values();
                if ($affected->count() > 2) {
                    throw SafeValidationException::forField('movement', 'cheque_return_link_conflict');
                }
            }

            foreach ($affected as $movement) {
                if ($movement->currency !== $original->currency || abs((float) $movement->amount - (float) $original->amount) > 0.00005 || $movement->check_status === 'cancelled') {
                    throw SafeValidationException::forField('movement', 'cheque_return_link_conflict');
                }
                if ($date < $movement->movement_date->toDateString() || $date > today()->toDateString()) {
                    throw SafeValidationException::forField('date', 'cheque_return_invalid_date');
                }
                if ($correctReturn && ($movement->check_status !== 'bounced' || ! $movement->check_returned_on)) {
                    throw SafeValidationException::forField('movement', 'cheque_return_link_conflict');
                }
                if (! $correctReturn && $movement->check_status === 'bounced') {
                    continue;
                }
                if (app(AccountingPeriodService::class)->isClosed($movement->movement_date) || app(AccountingPeriodService::class)->isClosed($date)
                    || ($correctReturn && app(AccountingPeriodService::class)->isClosed($movement->check_returned_on))) {
                    throw SafeValidationException::forField('date', 'cheque_return_closed_period');
                }
            }

            foreach ($affected as $movement) {
                if (! $correctReturn && $movement->check_status === 'bounced') {
                    continue;
                }

                $before = [...app(CashMovementCredit::class)->snapshot($movement), 'check_returned_on' => $movement->check_returned_on?->toDateString(), 'check_return_reason' => $movement->check_return_reason];
                $movement->check_status = 'bounced';
                $movement->check_returned_on = $date;
                $movement->check_return_reason = $reason;
                $movement->updated_by = $actorId;
                $movement->save();
                app(CashMovementAllocations::class)->refreshLinkedBalances($movement);
                app(LedgerPostingService::class)->sync($movement);
                app(FinanceAuditService::class)->record($movement, $correctReturn ? 'cheque_return_corrected' : 'check_status_changed', $actorId, $reason, $before, [...app(CashMovementCredit::class)->snapshot($movement), 'check_returned_on' => $date, 'check_return_reason' => $reason]);
            }

            return $original->fresh(app(CashMovementCredit::class)->relations());
        }, 3);
    }

    public function updateCheckStatus(
        CashMovement $movement,
        string $status,
        int $actorId,
    ): CashMovement {
        if ($status === 'bounced' && $movement->status === 'posted' && $movement->method === 'check' && $movement->check_status !== 'bounced') {
            return $this->returnCheque((int) $movement->id, today()->toDateString(), null, $actorId);
        }

        return DB::transaction(function () use ($movement, $status, $actorId): CashMovement {
            $locked = CashMovement::query()->lockForUpdate()->findOrFail($movement->id);

            if ($locked->method !== 'check') {
                throw ValidationException::withMessages([
                    'method' => ['This cash movement is not a check.'],
                ]);
            }

            if ($locked->status !== 'posted') {
                throw ValidationException::withMessages([
                    'status' => ['Check status can only be updated after the cash movement is posted.'],
                ]);
            }

            if ($locked->check_returned_on && $status !== 'bounced') {
                throw SafeValidationException::forField('status', 'cheque_return_use_correction');
            }

            $before = app(CashMovementCredit::class)->snapshot($locked);
            $locked->check_status = $status;
            $locked->updated_by = $actorId;
            $locked->save();

            app(CashMovementAllocations::class)->refreshLinkedBalances($locked);

            app(FinanceAuditService::class)->record(
                $locked,
                'check_status_changed',
                $actorId,
                null,
                $before,
                app(CashMovementCredit::class)->snapshot($locked),
            );

            return $locked->fresh(app(CashMovementCredit::class)->relations());
        }, 3);
    }
}
