<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceInstallation;
use App\Models\MarketplacePlan;
use App\Models\MarketplaceTool;
use App\Models\Organization;
use App\Models\User;
use App\Services\Billing\StripeBillingGateway;
use App\Services\Platform\PlatformAudit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A workspace's use of a tool. Free plans and trials start immediately. A paid plan is recorded as a request and
 * only starts working once an administrator confirms the payment, the same way manual billing works.
 */
final class MarketplaceInstallService
{
    public function __construct(private readonly StripeBillingGateway $stripe) {}

    public function cardAvailable(): bool
    {
        return $this->stripe->configured();
    }

    /** Installs a tool, or requests another plan when it is already installed. */
    public function subscribe(Organization $organization, User $user, MarketplaceTool $tool, string $planKey, ?string $cycle, string $method = 'manual', ?string $reference = null, ?string $notes = null): MarketplaceInstallation
    {
        $liveVersion = $this->liveVersion($tool);

        if (! $tool->isAvailableTo($organization->id)) {
            throw ValidationException::withMessages(['tool' => ['This tool is limited to selected workspaces. Contact us to request access.']]);
        }

        $plan = $this->plan($tool, $planKey, $cycle);
        $existing = MarketplaceInstallation::query()->where('organization_id', $organization->id)->where('marketplace_tool_id', $tool->id)->first();

        if ($existing !== null && $existing->plan_key === $plan->key && $plan->billing_type !== 'subscription') {
            throw ValidationException::withMessages(['plan' => ['This plan is already active.']]);
        }

        $installation = $existing ?? new MarketplaceInstallation([
            'organization_id' => $organization->id,
            'marketplace_tool_id' => $tool->id,
            'version' => $liveVersion,
            'installed_by' => $user->id,
            'enabled' => true,
            'auto_renew' => true,
        ]);

        $startsTrial = $existing === null && $plan->billing_type === 'subscription' && $plan->trial_days > 0 && ! $this->trialUsed($organization, $tool);

        if ($plan->billing_type === 'free') {
            $installation->fill([
                'plan_key' => $plan->key, 'billing_cycle' => null, 'status' => 'active', 'requested_plan_key' => null,
                'requested_cycle' => null, 'amount_minor' => null, 'currency' => null, 'renews_at' => null, 'trial_ends_at' => null,
            ]);
        } elseif ($startsTrial) {
            $end = now()->addDays($plan->trial_days);
            $installation->fill([
                'plan_key' => $plan->key, 'billing_cycle' => $cycle, 'status' => 'active', 'requested_plan_key' => null,
                'requested_cycle' => null, 'amount_minor' => $plan->amountFor($cycle), 'currency' => $tool->currency,
                'trial_ends_at' => $end, 'renews_at' => $end,
            ]);
        } else {
            $installation->fill([
                'status' => $existing === null ? 'pending_payment' : $existing->status,
                'requested_plan_key' => $plan->key,
                'requested_cycle' => $cycle,
                'amount_minor' => $plan->amountFor($cycle),
                'currency' => $tool->currency,
                'payment_method' => $method,
                'payment_reference' => $method === 'manual' ? $reference : null,
                'payment_notes' => $method === 'manual' ? $notes : null,
            ]);
        }

        $installation->save();

        if ($startsTrial) {
            DB::table('marketplace_trial_uses')->insertOrIgnore(['organization_id' => $organization->id, 'marketplace_tool_id' => $tool->id, 'started_at' => now()]);
        }

        PlatformAudit::record('marketplace.subscribe', $tool->slug.' / org '.$organization->id, ['plan' => $plan->key, 'status' => $installation->status]);

        return $installation;
    }

    /** Sends the customer to Stripe to pay for the plan they requested. */
    public function cardCheckoutUrl(MarketplaceInstallation $installation, User $user): string
    {
        $plan = $installation->tool->plans()->where('key', $installation->requested_plan_key)->first();

        if ($plan === null || $installation->amount_minor === null) {
            throw ValidationException::withMessages(['plan' => ['There is nothing to pay for.']]);
        }

        $interval = $plan->billing_type === 'subscription' ? ($installation->requested_cycle === 'yearly' ? 'year' : 'month') : null;

        return $this->stripe->marketplaceCheckoutUrl(
            $installation->organization,
            $user,
            $installation->tool->name_en.' - '.$plan->name_en,
            (int) $installation->amount_minor,
            (string) $installation->currency,
            $interval,
            ['marketplace_installation_id' => (string) $installation->id],
        );
    }

    /** Admin confirms the money arrived (or Stripe reports it): the requested plan becomes the active one. */
    public function confirmPayment(MarketplaceInstallation $installation, ?string $providerSubscriptionId = null): MarketplaceInstallation
    {
        DB::transaction(function () use ($installation, $providerSubscriptionId): void {
            /* Re-read under a lock, so an admin click and a Stripe event arriving together confirm only once. */
            $installation->setRawAttributes(MarketplaceInstallation::query()->whereKey($installation->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);

            if ($installation->requested_plan_key === null) {
                throw ValidationException::withMessages(['installation' => ['There is no pending payment.']]);
            }

            $plan = $installation->tool->plans()->where('key', $installation->requested_plan_key)->first();
            $cycle = $installation->requested_cycle;

            $installation->fill([
                'plan_key' => $installation->requested_plan_key,
                'billing_cycle' => $cycle,
                'status' => 'active',
                'requested_plan_key' => null,
                'requested_cycle' => null,
                'trial_ends_at' => null,
                'auto_renew' => true,
                'cancelled_at' => null,
                'provider_subscription_id' => $providerSubscriptionId ?? $installation->provider_subscription_id,
                'renews_at' => $plan?->billing_type === 'subscription' ? ($cycle === 'yearly' ? Carbon::now()->addYear() : Carbon::now()->addMonth()) : null,
            ])->save();
        });

        PlatformAudit::record('marketplace.payment_confirmed', $installation->tool->slug.' / org '.$installation->organization_id);

        return $installation;
    }

    /** Admin declines the pending request; a workspace with nothing active loses the installation row. */
    public function rejectPayment(MarketplaceInstallation $installation): void
    {
        if ($installation->plan_key === null) {
            $installation->delete();
        } else {
            $installation->fill(['requested_plan_key' => null, 'requested_cycle' => null, 'status' => 'active'])->save();
        }

        PlatformAudit::record('marketplace.payment_rejected', $installation->tool->slug.' / org '.$installation->organization_id);
    }

    /**
     * Removes a tool from a workspace. A card subscription is ended first; if Stripe cannot be reached the tool stays
     * installed, so the customer is never left paying for something they removed. A payment still waiting to be
     * confirmed blocks removal, because the money could arrive for a row that no longer exists.
     */
    public function uninstall(MarketplaceInstallation $installation): void
    {
        if ($installation->requested_plan_key !== null) {
            throw ValidationException::withMessages(['installation' => ['A payment for this tool is still waiting. Wait until it is confirmed or rejected before removing the tool.']]);
        }

        if ($installation->provider_subscription_id !== null) {
            try {
                $this->stripe->cancelSubscription($installation->provider_subscription_id);
            } catch (\RuntimeException) {
                throw ValidationException::withMessages(['installation' => ['Could not cancel the card subscription. Try again in a moment.']]);
            }
        }

        $slug = $installation->tool->slug;
        $organizationId = $installation->organization_id;
        $installation->delete();

        PlatformAudit::record('marketplace.uninstalled', $slug.' / org '.$organizationId);
    }

    private function trialUsed(Organization $organization, MarketplaceTool $tool): bool
    {
        return DB::table('marketplace_trial_uses')->where('organization_id', $organization->id)->where('marketplace_tool_id', $tool->id)->exists();
    }

    public function setEnabled(MarketplaceInstallation $installation, bool $enabled): MarketplaceInstallation
    {
        $installation->forceFill(['enabled' => $enabled])->save();

        return $installation;
    }

    public function setAutoRenew(MarketplaceInstallation $installation, bool $autoRenew): MarketplaceInstallation
    {
        if ($installation->provider_subscription_id !== null) {
            $this->stripe->setCancelAtPeriodEnd($installation->provider_subscription_id, ! $autoRenew);
        }

        $installation->forceFill(['auto_renew' => $autoRenew, 'cancelled_at' => $autoRenew ? null : now()])->save();
        PlatformAudit::record($autoRenew ? 'marketplace.resumed' : 'marketplace.cancelled', $installation->tool->slug.' / org '.$installation->organization_id);

        return $installation;
    }

    /**
     * Stripe events for a tool payment: the first payment activates the plan, later subscription updates keep the
     * renewal date and cancellation in step, and a deleted subscription simply stops renewing.
     *
     * @param  array<string, mixed>  $object
     */
    public function handleStripeEvent(string $type, array $object): void
    {
        $installation = MarketplaceInstallation::query()->find((int) ($object['metadata']['marketplace_installation_id'] ?? 0));

        if ($installation === null) {
            return;
        }

        if ($type === 'checkout.session.completed') {
            if (($object['payment_status'] ?? 'paid') === 'paid' && $installation->requested_plan_key !== null) {
                $this->confirmPayment($installation, is_string($object['subscription'] ?? null) ? $object['subscription'] : null);
            }

            return;
        }

        $end = isset($object['current_period_end']) ? Carbon::createFromTimestamp((int) $object['current_period_end']) : null;

        if ($type === 'customer.subscription.deleted') {
            $installation->forceFill(['auto_renew' => false, 'cancelled_at' => $installation->cancelled_at ?? now(), 'provider_subscription_id' => null, 'renews_at' => $end ?? $installation->renews_at])->save();

            return;
        }

        if ($type === 'customer.subscription.updated') {
            $cancelling = (bool) ($object['cancel_at_period_end'] ?? false);
            $installation->forceFill(['auto_renew' => ! $cancelling, 'cancelled_at' => $cancelling ? ($installation->cancelled_at ?? now()) : null, 'renews_at' => $end ?? $installation->renews_at])->save();
        }
    }

    public function applyUpdate(MarketplaceInstallation $installation): MarketplaceInstallation
    {
        $live = $this->liveVersion($installation->tool);
        $installation->forceFill(['version' => $live])->save();

        return $installation;
    }

    public function updateAvailable(MarketplaceInstallation $installation, ?string $liveVersion): bool
    {
        return $liveVersion !== null && version_compare($liveVersion, $installation->version, '>');
    }

    /** How many installed tools of a workspace have a newer published version. Drives the badge next to the store link. */
    public function updatesCount(int $organizationId): int
    {
        return MarketplaceInstallation::query()
            ->where('organization_id', $organizationId)
            ->with('tool.liveRelease')
            ->get()
            ->filter(fn (MarketplaceInstallation $installation): bool => $installation->tool?->visibility === 'public'
                && $this->updateAvailable($installation, $installation->tool->liveRelease?->version))
            ->count();
    }

    private function liveVersion(MarketplaceTool $tool): string
    {
        $version = $tool->liveRelease?->version;

        if ($version === null || $tool->visibility !== 'public') {
            throw ValidationException::withMessages(['tool' => ['This tool is not available.']]);
        }

        return $version;
    }

    private function plan(MarketplaceTool $tool, string $key, ?string $cycle): MarketplacePlan
    {
        $plan = $tool->plans()->where('key', $key)->first();

        if ($plan === null) {
            throw ValidationException::withMessages(['plan' => ['Unknown plan.']]);
        }

        if ($plan->billing_type === 'subscription' && $plan->amountFor($cycle) === null) {
            throw ValidationException::withMessages(['cycle' => ['Choose a billing cycle this plan offers.']]);
        }

        return $plan;
    }
}
