<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pins dashboard preferences, visits and KPI target behaviour.
 */
final class DashboardIntelligenceTargetsAndPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private const TARGETS = '/api/dashboard-intelligence/kpi-targets';

    public function test_preferences_default_then_save_deduplicated_and_record_a_visit(): void
    {
        [$user, $organization] = $this->workspace('owner');

        $this->getJson('/api/dashboard-intelligence')
            ->assertOk()
            ->assertJsonPath('data.preferences.layout', [
                'kpi_targets', 'trend_comparison', 'profitability', 'morning_actions', 'exceptions', 'changed_today',
            ])
            ->assertJsonPath('data.preferences.exception_only', false)
            ->assertJsonStructure(['data' => ['kpi_targets', 'trends', 'profitability', 'changed_today', 'changed_since', 'morning_actions', 'exceptions', 'generated_at']]);

        $this->assertDatabaseHas('dashboard_visits', ['organization_id' => $organization->id, 'user_id' => $user->id]);

        $this->patchJson('/api/dashboard-intelligence/preferences', [
            'layout' => ['exceptions', 'kpi_targets', 'exceptions'],
            'exception_only' => true,
        ])
            ->assertOk()
            ->assertExactJson(['data' => ['layout' => ['exceptions', 'kpi_targets'], 'exception_only' => true]]);

        $this->getJson('/api/dashboard-intelligence')
            ->assertOk()
            ->assertJsonPath('data.preferences.layout', ['exceptions', 'kpi_targets'])
            ->assertJsonPath('data.preferences.exception_only', true);
        $this->assertSame(1, DB::table('dashboard_preferences')->count());
        $this->assertSame(1, DB::table('dashboard_visits')->count());

        $this->patchJson('/api/dashboard-intelligence/preferences', ['layout' => ['nope'], 'exception_only' => true])
            ->assertStatus(422);
    }

    public function test_targets_are_created_updated_in_place_and_deleted_within_the_workspace(): void
    {
        [$user, $organization] = $this->workspace('owner');
        $body = ['metric' => 'sales_revenue', 'period' => 'monthly', 'target_value' => 5000, 'currency' => 'usd'];

        $created = $this->postJson(self::TARGETS, $body)
            ->assertCreated()
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.metric', 'sales_revenue')
            ->assertJsonPath('data.created_by', $user->id);
        $id = $created->json('data.id');

        $this->postJson(self::TARGETS, [...$body, 'target_value' => 7000, 'active' => false])
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.active', 0);
        $this->assertSame(1, DB::table('kpi_targets')->count());

        $this->postJson(self::TARGETS, ['metric' => 'new_customers', 'period' => 'monthly', 'target_value' => 5, 'currency' => 'USD'])
            ->assertCreated()
            ->assertJsonPath('data.currency', null);

        $this->patchJson(self::TARGETS.'/'.$id, [...$body, 'target_value' => 9000])
            ->assertOk()
            ->assertJsonPath('data.id', $id);
        $this->assertEquals(9000, DB::table('kpi_targets')->where('id', $id)->value('target_value'));

        $this->postJson(self::TARGETS, ['metric' => 'bogus', 'period' => 'monthly', 'target_value' => 1])->assertStatus(422);

        $other = Organization::create(['name' => 'Other workspace']);
        $foreign = DB::table('kpi_targets')->insertGetId([
            'organization_id' => $other->id, 'created_by' => $user->id, 'metric' => 'collections', 'period' => 'monthly',
            'target_value' => 10, 'currency' => 'USD', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->patchJson(self::TARGETS.'/'.$foreign, $body)->assertNotFound();
        $this->deleteJson(self::TARGETS.'/'.$foreign)->assertNotFound();

        $this->deleteJson(self::TARGETS.'/'.$id)->assertOk()->assertExactJson(['ok' => true]);
        $this->deleteJson(self::TARGETS.'/'.$id)->assertNotFound();
        $this->assertDatabaseHas('kpi_targets', ['id' => $foreign]);
    }

    public function test_a_member_without_the_target_permission_cannot_manage_targets(): void
    {
        $this->workspace('employee');
        $body = ['metric' => 'sales_revenue', 'period' => 'monthly', 'target_value' => 5000, 'currency' => 'USD'];

        $this->postJson(self::TARGETS, $body)->assertForbidden();
        $this->patchJson(self::TARGETS.'/1', $body)->assertForbidden();
        $this->deleteJson(self::TARGETS.'/1')->assertForbidden();
    }

    /** @return array{0: User, 1: Organization} */
    private function workspace(string $role): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Dashboard targets workspace', 'preferences' => ['currency' => 'USD']]);
        $organization->users()->attach($user->id, ['role' => $role]);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::from($role));

        return [$user, $organization];
    }
}
