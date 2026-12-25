<?php

namespace App\Actions\Platform;

use App\Models\BillingAccount;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GiftSubscriptionDays
{
    /**
     * Move a workspace's trial end or manual-period end forward by some free days.
     * Card subscriptions belong to Stripe and are never changed here.
     *
     * @throws ValidationException
     */
    public function execute(Organization $organization, int $days): BillingAccount
    {
        return DB::transaction(function () use ($organization, $days): BillingAccount {
            $account = BillingAccount::query()->where('organization_id', $organization->id)->lockForUpdate()->first();

            if (! $account) {
                return BillingAccount::query()->create([
                    'organization_id' => $organization->id,
                    'billing_source' => 'trial',
                    'status' => 'trialing',
                    'trial_ends_at' => now()->addDays($days),
                ]);
            }

            if (filled($account->provider_subscription_id) || $account->billing_source === 'stripe') {
                throw ValidationException::withMessages(['days' => 'This workspace pays by card through Stripe. Extend it from Stripe instead.']);
            }

            if ($account->billing_source === 'trial') {
                $account->forceFill([
                    'status' => 'trialing',
                    'trial_ends_at' => max(now(), $account->trial_ends_at ?? now())->addDays($days),
                ])->save();

                return $account;
            }

            if ($account->billing_source === 'manual') {
                $account->forceFill([
                    'status' => in_array($account->status, ['active', 'trialing'], true) ? $account->status : 'active',
                    'current_period_end' => max(now(), $account->current_period_end ?? now())->addDays($days),
                ])->save();

                return $account;
            }

            throw ValidationException::withMessages(['days' => 'This workspace subscription cannot be extended from here.']);
        });
    }
}
