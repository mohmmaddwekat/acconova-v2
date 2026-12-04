<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagePermissionGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_rule_points_at_a_real_permission(): void
    {
        $known = array_keys(WorkspaceFeaturePermissions::permissions());

        foreach (WorkspaceFeaturePermissions::pagePermissionRules() as $pattern => $permissions) {
            foreach ($permissions as $permission) {
                $this->assertContains($permission, $known, "Page rule [{$pattern}] uses unknown permission [{$permission}].");
            }
        }
    }

    public function test_a_member_without_the_permission_is_refused_the_page_even_with_the_direct_url(): void
    {
        [$organization, $member] = $this->workspaceWithMember(['products.view']);

        foreach (['/app/finance/approvals', '/app/staff/payroll', '/app/finance/budgets', '/app/reports/builder', '/app/audit'] as $url) {
            $this->actingAs($member)
                ->withSession([OrganizationAccess::SESSION_KEY => $organization->id])
                ->get($url)
                ->assertForbidden();
        }
    }

    public function test_a_member_with_the_permission_is_not_blocked_by_the_gate(): void
    {
        [$organization, $member] = $this->workspaceWithMember(['finance.approvals.view']);

        $status = $this->actingAs($member)
            ->withSession([OrganizationAccess::SESSION_KEY => $organization->id])
            ->get('/app/finance/approvals')
            ->getStatusCode();

        $this->assertNotSame(403, $status);
    }

    public function test_the_owner_is_not_blocked_by_the_gate(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Gate workspace']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);

        $status = $this->actingAs($owner)
            ->withSession([OrganizationAccess::SESSION_KEY => $organization->id])
            ->get('/app/finance/approvals')
            ->getStatusCode();

        $this->assertNotSame(403, $status);
    }

    /**
     * @param  list<string>  $permissions
     * @return array{0: Organization, 1: User}
     */
    private function workspaceWithMember(array $permissions): array
    {
        $member = User::factory()->create();
        $organization = Organization::create(['name' => 'Gate workspace']);
        $organization->users()->attach($member->id, ['role' => 'employee']);

        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $role = WorkspaceRole::create([
            'name' => 'Limited',
            'base_role' => 'employee',
            'is_custom' => true,
            'permissions' => $permissions,
        ]);

        Membership::withoutGlobalScopes()
            ->where('user_id', $member->id)
            ->where('organization_id', $organization->id)
            ->update(['workspace_role_id' => $role->id]);

        app(TenantContext::class)->clear();
        WorkspacePermissions::flushCustomCache();

        return [$organization, $member];
    }
}
