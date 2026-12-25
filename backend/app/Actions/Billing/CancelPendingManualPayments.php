<?php

namespace App\Actions\Billing;

use App\Models\BillingManualPayment;

class CancelPendingManualPayments
{
    /**
     * Cancel the workspace's pending offline requests after it switched to
     * online checkout.
     */
    public function execute(int $organizationId): void
    {
        BillingManualPayment::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->update([
                'status' => 'cancelled',
                'reviewed_at' => now(),
                'rejection_reason' => 'Customer switched to Stripe checkout.',
                'updated_at' => now(),
            ]);
    }
}
