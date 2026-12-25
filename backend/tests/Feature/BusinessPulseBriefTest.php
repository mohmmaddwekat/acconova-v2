<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BusinessPulseBriefTest extends TestCase
{
    use RefreshDatabase;

    public function test_brief_returns_zero_counts_for_an_empty_workspace(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Pulse brief workspace']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $this->getJson('/api/business-pulse/brief')
            ->assertOk()
            ->assertJsonPath('data.overdue_sales', 0)
            ->assertJsonPath('data.overdue_purchases', 0)
            ->assertJsonPath('data.low_stock', 0)
            ->assertJsonPath('data.overdue_tasks', 0)
            ->assertJsonPath('data.due_payments', 0)
            ->assertJsonPath('data.inactive_customers', 0)
            ->assertJsonStructure(['data' => ['generated_at']]);
    }
}
