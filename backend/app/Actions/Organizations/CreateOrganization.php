<?php

namespace App\Actions\Organizations;

use App\Enums\OrganizationRole;
use App\Events\OrganizationCreated;
use App\Models\BillingAccount;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateOrganization
{
    /**
     * Create an organization and its immutable owner membership atomically.
     *
     * Either both records are committed or neither record remains.
     *
     * @param  array{name: string}  $data
     */
    public function execute(User $owner, array $data): Organization
    {
        return DB::transaction(function () use ($owner, $data): Organization {
            $organization = Organization::create($data);

            $organization->users()->attach($owner->id, [
                'role' => OrganizationRole::Owner->value,
            ]);

            $this->startTrial($organization);

            /*
             * The event implements ShouldDispatchAfterCommit, so listeners
             * never observe an organization whose transaction was rolled back.
             */
            OrganizationCreated::dispatch($organization, $owner);

            return $organization;
        });
    }

    /**
     * A new workspace gets the free trial whichever payment method it later chooses (card or manual
     * transfer). When the trial ends without a payment the workspace is locked until one is made.
     */
    private function startTrial(Organization $organization): void
    {
        $days = (int) config('billing.trial_days', 0);

        if (! config('billing.enabled') || $days < 1) {
            return;
        }

        BillingAccount::query()->create([
            'organization_id' => $organization->id,
            'billing_source' => 'trial',
            'status' => 'trialing',
            'trial_ends_at' => now()->addDays($days),
        ]);
    }
}
