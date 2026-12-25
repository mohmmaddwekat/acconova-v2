<?php

namespace App\Actions\Platform;

use App\Models\BillingManualPayment;
use App\Models\User;
use App\Services\Platform\ManualPaymentConfirmer;
use Illuminate\Support\Facades\DB;

class RejectManualPayment
{
    public function __construct(private ManualPaymentConfirmer $confirmer) {}

    public function execute(User $admin, BillingManualPayment $payment, string $reason): BillingManualPayment
    {
        return DB::transaction(function () use ($admin, $payment, $reason): BillingManualPayment {
            $locked = $this->confirmer->lockPending($payment);

            $locked->forceFill([
                'status' => 'rejected',
                'reviewed_by_user_id' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => trim($reason),
            ])->save();

            return $this->confirmer->withRelations($locked);
        });
    }
}
