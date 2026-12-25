<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/**
 * Pins the notification rules, audit center and bulk action history endpoints.
 */
class GovernanceEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->organization = Organization::create(['name' => 'Governance Co']);
        $this->signInAs('owner');
    }

    private function signInAs(string $role): User
    {
        $user = User::factory()->create();
        $this->organization->users()->attach($user->id, ['role' => $role]);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(array $overrides = []): array
    {
        return [...['name' => 'Big payments', 'field' => 'amount', 'operator' => 'gt', 'threshold' => '100'], ...$overrides];
    }

    public function test_notification_rules_are_personal_and_can_be_changed_and_deleted(): void
    {
        $id = (int) $this->postJson('/api/notification-rules', $this->rule())->assertCreated()->assertJsonPath('data.active', 1)->json('data.id');
        $this->patchJson("/api/notification-rules/{$id}", $this->rule(['name' => 'Renamed', 'active' => false]))->assertOk()->assertJsonPath('data.name', 'Renamed')->assertJsonPath('data.active', 0);
        $this->postJson('/api/notification-rules', $this->rule(['field' => 'bogus']))->assertUnprocessable();

        $this->getJson('/api/notification-rules')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.fields.0', 'amount');

        $this->signInAs('manager');
        $this->getJson('/api/notification-rules')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson("/api/notification-rules/{$id}", $this->rule())->assertNotFound();
        $this->deleteJson("/api/notification-rules/{$id}")->assertNotFound();

        $this->postJson('/api/notification-rules', $this->rule())->assertCreated();
        $this->deleteJson("/api/notification-rules/{$id}")->assertNotFound();
    }

    public function test_audit_center_and_bulk_history_respond_with_filters(): void
    {
        $this->getJson('/api/audit-center')->assertOk()->assertJsonStructure(['data', 'filters' => ['users', 'types', 'actions']]);
        $this->getJson('/api/audit-center?from=nope')->assertUnprocessable();
        $this->getJson('/api/bulk-action-history?entity_type=party')->assertOk()->assertJsonStructure(['data', 'filters' => ['users']]);
        $this->getJson('/api/bulk-action-history?entity_type=other')->assertUnprocessable();

        $this->signInAs('employee');
        $this->getJson('/api/audit-center')->assertForbidden();
    }

    public function test_restore_center_lists_and_restores_deleted_records(): void
    {
        $party = (int) $this->postJson('/api/parties', ['type' => 'company', 'company_name' => 'Gone Co', 'roles' => ['customer']])->assertCreated()->json('data.id');
        $this->deleteJson("/api/parties/{$party}")->assertSuccessful();

        $this->getJson('/api/restore-center')->assertOk()->assertJsonPath('data.0.type', 'party')->assertJsonPath('data.0.name', 'Gone Co')->assertJsonPath('reversible_changes_url', '/app/audit');
        $this->postJson("/api/restore-center/bogus/{$party}")->assertUnprocessable();
        $this->postJson('/api/restore-center/party/999999')->assertNotFound();
        $this->postJson("/api/restore-center/party/{$party}")->assertOk()->assertJsonPath('data.type', 'party')->assertJsonPath('data.url', "/app/parties?focus={$party}");
        $this->getJson('/api/restore-center')->assertOk()->assertJsonCount(0, 'data');

        $this->signInAs('employee');
        $this->getJson('/api/restore-center')->assertForbidden();
    }
}
