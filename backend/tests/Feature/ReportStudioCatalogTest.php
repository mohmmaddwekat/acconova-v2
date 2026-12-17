<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReportStudioCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_tools_cannot_return_a_generic_financial_summary_as_a_report(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Synthetic workspace']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        $features = collect($this->getJson('/api/report-studio')->assertOk()->json('features'));
        $this->assertCount(40, $features);
        $this->assertCount(28, $features->where('runnable', true));
        $tools = $features->where('runnable', false)->pluck('key');
        $this->assertCount(12, $tools);

        foreach ($tools as $tool) {
            $this->postJson('/api/report-studio/run', ['feature' => $tool])->assertUnprocessable()->assertJsonValidationErrors('feature');
            $this->postJson('/api/report-studio/drill-down', [
                'feature' => $tool, 'date_from' => '2026-01-01', 'date_to' => '2026-01-31',
            ])->assertUnprocessable()->assertJsonValidationErrors('feature');
        }

        $this->postJson('/api/report-studio/run', ['feature' => 'audit-report', 'date_from' => '2026-01-01', 'date_to' => '2026-01-31'])
            ->assertOk()->assertJsonPath('data.feature', 'audit-report');
    }
}
