<?php

namespace Tests\Feature;

use App\Models\BillingAccount;
use App\Models\Organization;
use App\Models\PlatformRelease;
use App\Models\User;
use App\Services\Platform\PlatformReleaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformReleaseTest extends TestCase
{
    use RefreshDatabase;

    private function admin(?array $permissions = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN, 'platform_permissions' => $permissions])->save();

        return $user;
    }

    /** @return array{0: User, 1: Organization} */
    private function workspace(string $name, ?string $plan): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => $name]);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        if ($plan) {
            BillingAccount::query()->create(['organization_id' => $organization->id, 'billing_source' => 'manual', 'plan_key' => $plan, 'status' => 'active', 'current_period_end' => now()->addMonth()]);
        }

        return [$user, $organization];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title_ar' => 'متجر الأدوات', 'title_en' => 'Tools marketplace', 'status' => 'released', 'delivery' => 'notification',
            'audience_type' => 'all', 'new_days' => 30, 'banner_days' => 7, 'link_url' => '/app/marketplace', 'feature_path' => '/app/marketplace',
        ], $overrides);
    }

    public function test_release_for_everyone_notifies_every_member_once(): void
    {
        [$first] = $this->workspace('A Co', 'starter');
        [$second] = $this->workspace('B Co', null);

        $this->actingAs($this->admin())->postJson('/admin/releases', $this->payload())->assertCreated()->assertJsonPath('release.notified_count', 2);

        $this->assertDatabaseHas('workspace_notifications', ['user_id' => $first->id, 'kind' => 'product_update', 'category' => 'product', 'url' => '/app/marketplace']);
        $this->assertDatabaseHas('workspace_notifications', ['user_id' => $second->id, 'kind' => 'product_update']);
    }

    public function test_plan_audience_only_reaches_matching_plans(): void
    {
        $plans = array_keys((array) config('billing.plans'));
        [$premium] = $this->workspace('Premium Co', $plans[0]);
        [$other] = $this->workspace('Other Co', $plans[1] ?? 'other');
        [$none] = $this->workspace('Free Co', null);

        $this->actingAs($this->admin())->postJson('/admin/releases', $this->payload(['audience_type' => 'plans', 'plan_keys' => [$plans[0]]]))->assertCreated();

        $this->assertDatabaseHas('workspace_notifications', ['user_id' => $premium->id]);
        $this->assertDatabaseMissing('workspace_notifications', ['user_id' => $other->id]);
        $this->assertDatabaseMissing('workspace_notifications', ['user_id' => $none->id]);
    }

    public function test_coming_soon_then_publish_sends_each_stage_once_and_editing_does_not_resend(): void
    {
        [$user] = $this->workspace('Stage Co', null);
        $admin = $this->admin();

        $id = $this->actingAs($admin)->postJson('/admin/releases', $this->payload(['status' => 'coming_soon', 'delivery' => 'both']))->assertCreated()->json('release.id');
        $this->actingAs($admin)->putJson("/admin/releases/{$id}", $this->payload(['status' => 'coming_soon', 'delivery' => 'both', 'title_en' => 'Renamed']))->assertOk();

        $this->assertSame(1, DB::table('workspace_notifications')->where('user_id', $user->id)->count());

        $this->actingAs($admin)->postJson("/admin/releases/{$id}/publish")->assertOk();

        $this->assertSame(2, DB::table('workspace_notifications')->where('user_id', $user->id)->count());
        $release = PlatformRelease::query()->findOrFail($id);
        $this->assertSame('released', $release->status);
        $this->assertTrue($release->new_until->isBetween(now()->addDays(29), now()->addDays(31)));
    }

    public function test_banner_and_new_badge_follow_audience_and_expire(): void
    {
        [, $organization] = $this->workspace('Badge Co', null);
        $service = app(PlatformReleaseService::class);

        $this->actingAs($this->admin())->postJson('/admin/releases', $this->payload(['delivery' => 'banner']))->assertCreated();

        $this->assertCount(1, $service->bannersFor($organization->id));
        $this->assertSame(['/app/marketplace'], $service->newPathsFor($organization->id));

        $this->travel(8)->days();
        $this->assertCount(0, $service->bannersFor($organization->id));
        $this->assertSame(['/app/marketplace'], $service->newPathsFor($organization->id));

        $this->travel(25)->days();
        $this->assertSame([], $service->newPathsFor($organization->id));
    }

    public function test_banner_is_hidden_from_workspaces_outside_the_plan_audience(): void
    {
        $plans = array_keys((array) config('billing.plans'));
        [, $premium] = $this->workspace('Prem Co', $plans[0]);
        [, $free] = $this->workspace('Free Co', null);

        $this->actingAs($this->admin())->postJson('/admin/releases', $this->payload(['delivery' => 'banner', 'audience_type' => 'plans', 'plan_keys' => [$plans[0]]]))->assertCreated();

        $service = app(PlatformReleaseService::class);
        $this->assertCount(1, $service->bannersFor($premium->id));
        $this->assertCount(0, $service->bannersFor($free->id));
    }

    public function test_access_is_limited_to_admins_with_the_releases_section(): void
    {
        $this->actingAs($this->admin(['overview', 'contacts']))->get('/admin/releases')->assertForbidden();
        $this->actingAs($this->admin(['overview', 'releases']))->get('/admin/releases')->assertOk();
        $this->actingAs($this->admin())->postJson('/admin/releases', ['title_ar' => 'x'])->assertStatus(422);
    }
}
