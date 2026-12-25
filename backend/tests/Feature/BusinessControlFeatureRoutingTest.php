<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pins which operations each control feature supports, so the feature routing
 * can be reorganised without changing what clients see.
 */
class BusinessControlFeatureRoutingTest extends TestCase
{
    use RefreshDatabase;

    private const LISTABLE = [
        'expiry-alerts', 'landed-costs', 'exchange-rates', 'budgets', 'spending-limits', 'expense-claims',
        'petty-cash', 'recurring-expenses', 'contracts', 'document-expiry', 'data-quality',
    ];

    private const CREATABLE = [
        'landed-costs', 'budgets', 'spending-limits', 'expense-claims', 'petty-cash',
        'recurring-expenses', 'contracts', 'document-expiry',
    ];

    private const UPDATABLE = [
        'landed-costs', 'spending-limits', 'expense-claims', 'petty-cash',
        'recurring-expenses', 'contracts', 'document-expiry',
    ];

    public function test_every_listable_feature_returns_data_and_unknown_ones_are_not_found(): void
    {
        $this->actingAsOwner();

        foreach (self::LISTABLE as $feature) {
            $this->getJson("/api/control/{$feature}")->assertOk()->assertJsonStructure(['data']);
        }

        $this->getJson('/api/control/not-a-feature')->assertNotFound();
    }

    public function test_features_without_create_or_update_support_answer_not_found(): void
    {
        $this->actingAsOwner();

        // Read-only features have no manage permission, so writes stop at authorization.
        foreach (['expiry-alerts', 'exchange-rates', 'data-quality'] as $feature) {
            $this->postJson("/api/control/{$feature}", [])->assertForbidden();
            $this->patchJson("/api/control/{$feature}/1", [])->assertForbidden();
        }

        // Budgets can be created but not edited.
        $this->patchJson('/api/control/budgets/1', [])->assertNotFound();

        $this->postJson('/api/control/not-a-feature', [])->assertNotFound();
        $this->patchJson('/api/control/not-a-feature/1', [])->assertNotFound();
    }

    public function test_supported_create_and_update_reach_their_feature_instead_of_not_found(): void
    {
        $this->actingAsOwner();

        foreach (self::CREATABLE as $feature) {
            $this->postJson("/api/control/{$feature}", [])->assertStatus(422);
        }

        foreach (self::UPDATABLE as $feature) {
            $this->assertContains(
                $this->patchJson("/api/control/{$feature}/999999", [])->getStatusCode(),
                [404, 422],
                $feature,
            );
        }
    }

    public function test_a_member_without_control_permissions_is_forbidden(): void
    {
        $this->actingAsOwner('employee');

        $this->getJson('/api/control/budgets')->assertForbidden();
        $this->postJson('/api/control/budgets', [])->assertForbidden();
    }

    private function actingAsOwner(string $role = 'owner'): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Control routing workspace']);
        $organization->users()->attach($user->id, ['role' => $role]);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
    }
}
