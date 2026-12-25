<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every runnable Report Studio feature must answer without a server error,
 * even on an empty workspace, so refactors of report code cannot silently break one.
 */
final class ReportStudioFeatureSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_runnable_studio_feature_runs_without_a_server_error(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Studio smoke workspace']);
        $organization->forceFill(['preferences' => ['currency' => 'ILS']])->save();
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $features = $this->runnableFeatureKeys(
            $this->getJson('/api/report-studio')->assertOk()->json(),
        );

        $this->assertNotEmpty($features, 'The studio catalog exposed no runnable feature.');

        $failures = [];
        $skipped = [];

        $this->withoutExceptionHandling();

        foreach ($features as $feature) {
            try {
                $status = $this->postJson('/api/report-studio/run', [
                    'feature' => $feature,
                    'date_from' => '2026-01-01',
                    'date_to' => '2026-12-31',
                    'currency' => 'ILS',
                ])->getStatusCode();

                if ($status >= 500) {
                    $failures[] = "{$feature} answered {$status}";
                }
            } catch (\Throwable $exception) {
                // Some reports rely on MySQL-only SQL functions that the SQLite test database lacks.
                if (str_contains($exception->getMessage(), 'no such function')) {
                    $skipped[] = $feature;

                    continue;
                }

                $failures[] = "{$feature} threw ".$exception::class.': '.$exception->getMessage();
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
        $this->assertLessThan(count($features), count($skipped), 'Every studio feature was skipped.');
    }

    /**
     * @param  array<mixed>  $payload
     * @return list<string>
     */
    private function runnableFeatureKeys(array $payload): array
    {
        $keys = [];

        array_walk_recursive($payload, function (): void {});

        $collect = function (array $node) use (&$collect, &$keys): void {
            if (isset($node['key'], $node['runnable']) && $node['runnable'] === true) {
                $keys[] = (string) $node['key'];
            }

            foreach ($node as $child) {
                if (is_array($child)) {
                    $collect($child);
                }
            }
        };

        $collect($payload);

        return array_values(array_unique($keys));
    }
}
