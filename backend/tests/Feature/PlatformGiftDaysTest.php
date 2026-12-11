<?php

namespace Tests\Feature;

use App\Models\BillingAccount;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformGiftDaysTest extends TestCase
{
    use RefreshDatabase;

    private function admin(?array $permissions = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN, 'platform_permissions' => $permissions])->save();

        return $user;
    }

    private function gift(User $admin, Organization $organization, int $days = 7)
    {
        return $this->actingAs($admin)->postJson("/admin/organizations/{$organization->id}/gift-days", [
            'days' => $days, 'reason' => 'Goodwill after downtime',
        ]);
    }

    public function test_days_are_added_to_a_running_trial(): void
    {
        $organization = Organization::create(['name' => 'Trial Co']);
        $end = now()->addDays(3)->startOfSecond();
        BillingAccount::query()->create(['organization_id' => $organization->id, 'billing_source' => 'trial', 'status' => 'trialing', 'trial_ends_at' => $end]);

        $this->gift($this->admin(), $organization)->assertOk();

        $this->assertTrue($end->copy()->addDays(7)->equalTo(BillingAccount::query()->sole()->trial_ends_at));
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'subscription.days_gifted', 'subject' => 'Trial Co']);
    }

    public function test_an_expired_trial_restarts_from_today(): void
    {
        $organization = Organization::create(['name' => 'Late Co']);
        BillingAccount::query()->create(['organization_id' => $organization->id, 'billing_source' => 'trial', 'status' => 'trialing', 'trial_ends_at' => now()->subDays(20)]);

        $this->gift($this->admin(), $organization, 10)->assertOk();

        $ends = BillingAccount::query()->sole()->trial_ends_at;
        $this->assertTrue($ends->isBetween(now()->addDays(9), now()->addDays(11)));
    }

    public function test_a_workspace_without_subscription_gets_a_new_trial(): void
    {
        $organization = Organization::create(['name' => 'Fresh Co']);

        $this->gift($this->admin(), $organization, 14)->assertOk();

        $account = BillingAccount::query()->where('organization_id', $organization->id)->sole();
        $this->assertSame('trial', $account->billing_source);
        $this->assertSame('trialing', $account->status);
    }

    public function test_manual_period_is_extended_but_stripe_subscriptions_are_refused(): void
    {
        $manual = Organization::create(['name' => 'Manual Co']);
        $end = now()->addDays(5)->startOfSecond();
        BillingAccount::query()->create(['organization_id' => $manual->id, 'billing_source' => 'manual', 'status' => 'active', 'current_period_end' => $end]);

        $this->gift($this->admin(), $manual)->assertOk();
        $this->assertTrue($end->copy()->addDays(7)->equalTo(BillingAccount::query()->sole()->current_period_end));

        $card = Organization::create(['name' => 'Card Co']);
        BillingAccount::query()->create(['organization_id' => $card->id, 'billing_source' => 'stripe', 'provider_subscription_id' => 'sub_123', 'status' => 'active']);

        $this->gift($this->admin(), $card)->assertStatus(422);
    }

    public function test_reason_is_required_and_permission_is_enforced(): void
    {
        $organization = Organization::create(['name' => 'Rules Co']);

        $this->actingAs($this->admin())->postJson("/admin/organizations/{$organization->id}/gift-days", ['days' => 5])->assertStatus(422);
        $this->gift($this->admin(['overview', 'contacts']), $organization)->assertForbidden();
        $this->gift(User::factory()->create(), $organization)->assertForbidden();
    }
}
