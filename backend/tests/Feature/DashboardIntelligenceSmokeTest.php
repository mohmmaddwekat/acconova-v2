<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DashboardIntelligenceSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_intelligence_loads_for_an_empty_workspace(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Dashboard smoke workspace']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $this->getJson('/api/dashboard-intelligence')->assertOk();
    }

    public function test_preferences_reject_an_empty_payload(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Dashboard preferences workspace']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $this->patchJson('/api/dashboard-intelligence/preferences', [])->assertStatus(422);
    }
}
