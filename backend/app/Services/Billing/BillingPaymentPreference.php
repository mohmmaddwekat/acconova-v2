<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Organization;
use Carbon\CarbonInterface;

/**
 * The payment method a workspace chose once ("stripe" card or "manual" transfer). It can be changed at
 * any time, but a method that is still paid up keeps running until its period ends: switching from a
 * card subscription stops its renewal, switching from a manual period just leaves it unrenewed. The
 * new method takes over when the current period ends, so the workspace is never billed twice.
 */
final class BillingPaymentPreference
{
    public const CARD = 'card';

    public const MANUAL = 'manual';

    public function __construct(
        private readonly BillingGrowthService $growth,
    ) {}

    public function current(Organization $organization): string
    {
        $chosen = $organization->preferences['billing_payment_method'] ?? null;

        if (in_array($chosen, [self::CARD, self::MANUAL], true)) {
            return $chosen;
        }

        $source = BillingAccount::query()->where('organization_id', $organization->id)->value('billing_source');

        return $source === self::MANUAL ? self::MANUAL : self::CARD;
    }

    public function hasLiveStripeSubscription(?BillingAccount $account): bool
    {
        return $account !== null
            && filled($account->provider_subscription_id)
            && in_array($account->status, ['active', 'trialing', 'past_due', 'unpaid'], true);
    }

    public function hasLiveManualPeriod(?BillingAccount $account): bool
    {
        return $account !== null
            && $account->billing_source === self::MANUAL
            && ! filled($account->provider_subscription_id)
            && $account->current_period_end instanceof CarbonInterface
            && $account->current_period_end->isFuture();
    }

    /** When a chosen method that differs from the running one takes over, or null when nothing is pending. */
    public function switchesAt(Organization $organization): ?CarbonInterface
    {
        $account = BillingAccount::query()->where('organization_id', $organization->id)->first();
        $running = $this->hasLiveStripeSubscription($account)
            ? self::CARD
            : ($this->hasLiveManualPeriod($account) ? self::MANUAL : null);

        if ($running === null || $running === $this->current($organization)) {
            return null;
        }

        return $account?->current_period_end;
    }

    /** Switch limits so the method can not be flipped back and forth: 3 a day, 8 a week, 20 a month. */
    private const SWITCH_LIMITS = [[1, 3], [7, 8], [30, 20]];

    public function set(Organization $organization, string $method): void
    {
        $account = BillingAccount::query()->where('organization_id', $organization->id)->first();
        $preferences = (array) ($organization->preferences ?? []);

        if ($this->current($organization) === $method) {
            return;
        }

        $switches = collect((array) ($preferences['billing_payment_method_switches'] ?? []))
            ->map(fn ($at) => (int) $at)
            ->filter(fn (int $at): bool => $at > now()->subDays(30)->timestamp)
            ->values();

        foreach (self::SWITCH_LIMITS as [$days, $max]) {
            if ($switches->filter(fn (int $at): bool => $at > now()->subDays($days)->timestamp)->count() >= $max) {
                throw new BillingFlowException(
                    'PAYMENT_SWITCH_LIMIT',
                    "The payment method was changed too often ({$max} per {$days} day(s)). Try again later.",
                );
            }
        }

        /* Stop (or resume) the card renewal first: if the provider refuses, nothing was changed. */
        if ($this->hasLiveStripeSubscription($account)) {
            if ($method === self::MANUAL && ! $account->cancel_at_period_end) {
                $this->growth->scheduleCancellation($organization, 'other', 'Switched to manual payment');
            }

            if ($method === self::CARD && $account->cancel_at_period_end) {
                $this->growth->resumeRenewal($organization);
            }
        }

        $preferences['billing_payment_method'] = $method;
        $preferences['billing_payment_method_switches'] = $switches->push(now()->timestamp)->all();
        $organization->preferences = $preferences;
        $organization->save();
    }
}
