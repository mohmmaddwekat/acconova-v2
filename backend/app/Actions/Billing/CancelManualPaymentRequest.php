<?php

namespace App\Actions\Billing;

use App\Models\BillingManualPayment;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;

class CancelManualPaymentRequest
{
    /**
     * Cancel a pending request that belongs to the workspace.
     *
     * @throws ValidationException
     */
    public function execute(Organization $organization, BillingManualPayment $payment): void
    {
        abort_unless((int) $payment->organization_id === (int) $organization->id, 404);

        if ($payment->status !== 'pending') {
            throw ValidationException::withMessages([
                'payment' => 'Only a pending manual payment request can be cancelled.',
            ]);
        }

        $payment->forceFill([
            'status' => 'cancelled',
            'reviewed_at' => now(),
            'rejection_reason' => 'Cancelled by customer.',
        ])->save();
    }
}
