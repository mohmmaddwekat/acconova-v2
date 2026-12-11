<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\PlatformPromotion;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformPromotionTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(?array $permissions = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN, 'platform_permissions' => $permissions])->save();

        return $user;
    }

    /** @return array{0: User, 1: Organization} */
    private function workspace(string $name): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => $name]);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        return [$user, $organization];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'code' => 'welcome20', 'name' => 'Welcome', 'type' => 'percent', 'value' => 20, 'active' => true,
        ], $overrides);
    }

    public function test_admin_creates_updates_and_removes_an_unused_offer(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->postJson('/admin/promotions', $this->payload())->assertCreated()->assertJsonPath('promotion.code', 'WELCOME20');
        $promotion = PlatformPromotion::query()->sole();

        $this->actingAs($admin)->putJson("/admin/promotions/{$promotion->id}", $this->payload(['value' => 30]))->assertOk();
        $this->assertSame(30, (int) $promotion->fresh()->value);

        $this->actingAs($admin)->deleteJson("/admin/promotions/{$promotion->id}")->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('platform_promotions', ['id' => $promotion->id]);
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'promotion.created', 'subject' => 'WELCOME20']);
    }

    public function test_offer_rules_are_validated(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->postJson('/admin/promotions', $this->payload(['value' => 150]))->assertStatus(422);
        $this->actingAs($admin)->postJson('/admin/promotions', $this->payload(['type' => 'fixed']))->assertStatus(422);

        $this->actingAs($admin)->postJson('/admin/promotions', $this->payload())->assertCreated();
        $this->actingAs($admin)->postJson('/admin/promotions', $this->payload())->assertStatus(422);
    }

    public function test_offers_page_follows_admin_permissions(): void
    {
        $this->actingAs($this->platformAdmin(['overview', 'contacts']))->get('/admin/promotions')->assertForbidden();
        $this->actingAs($this->platformAdmin(['overview', 'promotions']))->get('/admin/promotions')->assertOk();
    }

    public function test_customer_discount_is_applied_to_the_manual_payment_and_limited_per_workspace(): void
    {
        $planKey = (string) array_key_first(array_filter(
            (array) config('billing.plans'),
            fn ($plan) => (int) data_get($plan, 'display.month_amount_minor', 0) > 0,
        ));
        $base = (int) config("billing.plans.{$planKey}.display.month_amount_minor");

        PlatformPromotion::query()->create([
            'code' => 'HALF', 'name' => 'Half', 'type' => 'percent', 'value' => 50, 'active' => true, 'max_redemptions' => 1,
        ]);

        [$owner, $organization] = $this->workspace('Buyer Co');

        $request = ['plan_key' => $planKey, 'billing_interval' => 'month', 'method' => 'bank_transfer'];

        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id])->postJson('/api/billing/manual-payment-requests/promo-preview', $request + ['promo_code' => 'half'])
            ->assertOk()->assertJsonPath('total_minor', $base - intdiv($base, 2));

        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id])->postJson('/api/billing/manual-payment-requests', $request + ['promo_code' => 'half'])
            ->assertCreated()->assertJsonPath('data.amount_minor', $base - intdiv($base, 2));

        $this->assertDatabaseHas('platform_promotion_redemptions', ['organization_id' => $organization->id, 'discount_minor' => intdiv($base, 2)]);

        [$other, $second] = $this->workspace('Second Co');

        $this->actingAs($other)->withSession([OrganizationAccess::SESSION_KEY => $second->id])
            ->postJson('/api/billing/manual-payment-requests', $request + ['promo_code' => 'HALF'])
            ->assertStatus(422)->assertJsonValidationErrors('promo_code');
    }
}
