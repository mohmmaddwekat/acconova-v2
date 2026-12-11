<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_report_returns_totals_even_without_production(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Plastics Co']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        $this->getJson('/api/reports/production?from=2026-01-01&to=2026-12-31')->assertOk()
            ->assertJsonPath('data.totals.runs', 0)
            ->assertJsonPath('data.totals.quantity', 0)
            ->assertJsonStructure(['data' => ['products', 'materials', 'months']]);
    }
}
