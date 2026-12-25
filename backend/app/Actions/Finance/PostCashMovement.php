<?php

namespace App\Actions\Finance;

use App\Models\CashMovement;
use App\Models\User;
use App\Queries\Finance\CashMovementQuery;
use App\Services\Finance\CashMovementService;
use App\Services\Governance\ApprovalWorkflowService;
use Illuminate\Validation\ValidationException;

class PostCashMovement
{
    public function __construct(
        private CashMovementQuery $movements,
        private ApprovalWorkflowService $approvals,
        private CashMovementService $service,
    ) {}

    /**
     * Post a draft after the duplicate guard and approval workflow pass.
     *
     * @throws ValidationException when similar movements exist and were not acknowledged
     */
    public function execute(CashMovement $movement, User $user, bool $acknowledgeDuplicate): CashMovement
    {
        $duplicates = $this->movements->similarTo($movement);

        if ($duplicates->isNotEmpty() && ! $acknowledgeDuplicate) {
            throw ValidationException::withMessages([
                'duplicate' => [
                    'Possible duplicate cash movement detected: '
                    .$duplicates->pluck('number')->filter()->join(', ')
                    .'. Review the similar movement(s) and explicitly acknowledge before posting.',
                ],
            ]);
        }

        $this->approvals->assertPaymentApproved($movement, $user->id);

        return $this->service->post($movement, $user->id);
    }
}
