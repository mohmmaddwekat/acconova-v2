<?php

namespace App\Actions\Operations;

use App\Models\CashMovement;
use App\Models\User;
use App\Services\Finance\CashMovementService;
use Illuminate\Validation\ValidationException;

class PrepareReceiptAllocation
{
    public function __construct(private CashMovementService $cashMovements) {}

    /**
     * Start a correction of a posted customer receipt so it can be allocated to an invoice.
     *
     * @throws ValidationException when the movement is not a posted, partly unallocated customer receipt
     */
    public function execute(User $user, int $movementId): CashMovement
    {
        $movement = CashMovement::query()->with('allocations')->findOrFail($movementId);

        if ($movement->status !== 'posted' || $movement->direction !== 'incoming' || $movement->category !== 'customer_receipt' || ! $movement->party_id || $movement->reversal_of_id) {
            throw ValidationException::withMessages(['movement' => ['Only posted customer receipts can be prepared for allocation.']]);
        }

        $allocated = (float) $movement->allocations->sum(fn ($allocation): float => (float) $allocation->amount);

        if ((float) $movement->amount - $allocated <= 0.00005) {
            throw ValidationException::withMessages(['movement' => ['This receipt is already fully allocated.']]);
        }

        return $this->cashMovements->startCorrection($movement, 'Allocate previously unallocated receipt to customer invoice', $user->id);
    }
}
