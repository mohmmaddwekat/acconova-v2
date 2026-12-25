<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Organization;

class CheckoutEligibility
{
    /**
     * A workspace with a live subscription must manage it from the
     * subscription center; a prepaid manual period blocks card checkout until
     * it ends.
     *
     * @throws BillingFlowException
     */
    public function assertCanStartCheckout(Organization $organization): void
    {
        $existing = BillingAccount::query()->where('organization_id', $organization->id)->first();

        if (
            ! $existing
            || $existing->billing_source === 'trial'
            || in_array($existing->status, [null, 'canceled', 'incomplete_expired'], true)
        ) {
            return;
        }

        $manual = $existing->billing_source === 'manual';
        $manualPeriodExpired = $manual
            && $existing->current_period_end
            && $existing->current_period_end->isPast();

        if ($manualPeriodExpired) {
            return;
        }

        throw $manual
            ? new BillingFlowException('MANUAL_PERIOD_ACTIVE', 'Your prepaid manual billing period is still active. Stripe checkout becomes available when that paid period ends.')
            : new BillingFlowException('SUBSCRIPTION_ALREADY_EXISTS', 'An existing subscription must be managed from the subscription center.');
    }
}
