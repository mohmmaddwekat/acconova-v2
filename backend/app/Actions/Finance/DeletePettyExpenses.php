<?php

namespace App\Actions\Finance;

use App\Models\User;
use App\Queries\Finance\PettyExpenseQuery;
use App\Services\Finance\CashMovementService;
use Illuminate\Support\Facades\DB;

class DeletePettyExpenses
{
    public function __construct(
        private CashMovementService $cash,
        private PettyExpenseQuery $expenses,
    ) {}

    /**
     * Reverse posted petty expenses so they leave the log but keep the audit trail.
     *
     * @param  list<int>  $ids
     * @return int how many were reversed
     */
    public function execute(User $user, array $ids): int
    {
        $movements = $this->expenses->postedByIds($ids);
        $reason = __('Deleted from petty expenses');

        DB::transaction(function () use ($movements, $reason, $user): void {
            foreach ($movements as $movement) {
                $this->cash->reverse($movement, $reason, $user->id);
            }
        });

        return $movements->count();
    }
}
