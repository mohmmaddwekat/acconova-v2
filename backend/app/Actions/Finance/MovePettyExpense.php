<?php

namespace App\Actions\Finance;

use App\Models\CashMovement;
use App\Models\User;
use App\Queries\Finance\PettyExpenseQuery;
use App\Services\Finance\CashMovementService;
use App\Services\Governance\ApprovalWorkflowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MovePettyExpense
{
    public function __construct(
        private CashMovementService $cash,
        private ApprovalWorkflowService $approvals,
        private PettyExpenseQuery $expenses,
    ) {}

    /**
     * Move one posted petty expense to another date through a correction.
     *
     * @return array{id: int, awaiting_approval: bool}
     */
    public function execute(User $user, int $movementId, string $date): array
    {
        $source = $this->expenses->postedByIds([$movementId])->first();

        if ($source->movement_date?->format('Y-m-d') === $date) {
            return ['id' => $source->id, 'awaiting_approval' => false];
        }

        $replacement = DB::transaction(function () use ($source, $date, $user): CashMovement {
            $draft = $this->cash->startCorrection($source, __('Date changed from petty expenses'), $user->id);
            $draft->forceFill([
                'movement_date' => $date,
                'reference' => 'PETTY-'.str_replace('-', '', $date).'-'.$draft->category,
            ])->save();

            return $draft;
        });

        try {
            $this->approvals->assertPaymentApproved($replacement, $user->id);
            $this->cash->post($replacement, $user->id);
        } catch (ValidationException) {
            return ['id' => $replacement->id, 'awaiting_approval' => true];
        }

        return ['id' => $replacement->id, 'awaiting_approval' => false];
    }
}
