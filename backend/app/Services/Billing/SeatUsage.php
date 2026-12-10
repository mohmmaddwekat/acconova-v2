<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seats are the people the workspace pays for: every login account, plus every active
 * employee that has no login account. A suspended (inactive) employee is not counted;
 * putting one back to work needs a free seat.
 */
final class SeatUsage
{
    public function __construct(
        private readonly BillingAddonService $addons,
    ) {}

    public function used(int $organizationId): int
    {
        $accounts = (int) DB::table('memberships')
            ->where('organization_id', $organizationId)
            ->count();

        $employees = (int) DB::table('staff_members')
            ->where('organization_id', $organizationId)
            ->where('active', true)
            ->whereNull('deleted_at')
            ->where(fn ($query) => $query
                ->whereNull('user_id')
                ->orWhereNotIn('user_id', DB::table('memberships')
                    ->where('organization_id', $organizationId)
                    ->select('user_id')))
            ->count();

        return $accounts + $employees;
    }

    /** Seats included in the plan plus purchased seat add-ons; null when the plan sets no seat limit. */
    public function limit(int $organizationId): ?int
    {
        $planKey = BillingAccount::query()->where('organization_id', $organizationId)->value('plan_key');
        $limits = $planKey ? (array) config('billing.plans.'.$planKey.'.limits', []) : [];

        if (! isset($limits['seats'])) {
            return null;
        }

        $limit = max(0, (int) $limits['seats']);

        if (Schema::hasTable('billing_growth_addons')) {
            foreach ($this->addons->activeForOrganization($organizationId) as $key => $active) {
                if (config('billing_growth.addons.'.$key.'.unit') === 'seats') {
                    $limit += max(0, (int) ($active['entitlement'] ?? 0));
                }
            }
        }

        return $limit;
    }

    /** Refuse to take another seat when the workspace is already at its limit. */
    public function assertAvailable(int $organizationId, int $additional = 1): void
    {
        if (! (bool) config('billing.enabled', false) || ! (bool) config('billing.enforce_subscription', true)) {
            return;
        }

        $limit = $this->limit($organizationId);

        if ($limit === null || $this->used($organizationId) + $additional <= $limit) {
            return;
        }

        throw new HttpResponseException(response()->json([
            'message' => 'No free seat. Buy an extra seat before adding or re-activating a person.',
            'code' => 'SEATS_EXHAUSTED',
        ], 422));
    }
}
