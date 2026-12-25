<?php

namespace App\Queries\Billing;

use App\Models\BillingManualPayment;
use Illuminate\Database\Eloquent\Builder;

class PendingManualPaymentQuery
{
    /**
     * The workspace's pending subscription payment request, newest requested
     * first (the one shown to the customer).
     */
    public function latestRequested(int $organizationId): ?BillingManualPayment
    {
        return $this->base($organizationId)->latest('requested_at')->latest('id')->first();
    }

    /**
     * The pending request to update when the customer submits again.
     */
    public function latestCreated(int $organizationId): ?BillingManualPayment
    {
        return $this->base($organizationId)->latest('id')->first();
    }

    /**
     * Whether the reference is already used by another request of the workspace.
     */
    public function referenceIsUsed(int $organizationId, string $reference, ?int $exceptId): bool
    {
        return BillingManualPayment::query()
            ->where('organization_id', $organizationId)
            ->where('reference', $reference)
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->exists();
    }

    /**
     * @return Builder<BillingManualPayment>
     */
    private function base(int $organizationId)
    {
        return BillingManualPayment::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->whereNull('addon_key');
    }
}
