<?php

namespace Tests\Feature;

use App\Models\BillingAccount;
use App\Models\Organization;
use App\Models\User;
use App\Services\Billing\SeatUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeatUsageTest extends TestCase
{
    use RefreshDatabase;

    private function staff(int $organizationId, bool $active, ?int $userId = null): void
    {
        DB::table('staff_members')->insert([
            'organization_id' => $organizationId,
            'user_id' => $userId,
            'name' => 'Worker '.uniqid(),
            'basis' => 'monthly',
            'rate' => 100,
            'currency' => 'ILS',
            'started_on' => now()->toDateString(),
            'active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_only_active_employees_without_a_login_are_counted_and_a_full_workspace_refuses_more(): void
    {
        config(['billing.enabled' => true, 'billing.enforce_subscription' => true]);
        $organization = Organization::create(['name' => 'Seats Co']);
        $owner = User::factory()->create();
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        BillingAccount::query()->create([
            'organization_id' => $organization->id,
            'billing_source' => 'manual',
            'status' => 'active',
            'plan_key' => 'starter',
            'billing_interval' => 'year',
            'current_period_end' => now()->addMonth(),
        ]);

        $this->staff($organization->id, true);
        $this->staff($organization->id, false);
        $this->staff($organization->id, true, $owner->id);

        $seats = app(SeatUsage::class);

        $this->assertSame(2, $seats->used($organization->id));

        $limit = $seats->limit($organization->id);
        $this->assertNotNull($limit);

        for ($i = $seats->used($organization->id); $i < $limit; $i++) {
            $this->staff($organization->id, true);
        }

        $this->expectException(HttpResponseException::class);
        $seats->assertAvailable($organization->id);
    }
}
