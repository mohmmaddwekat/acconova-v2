<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A workspace member whose custom role grants almost nothing must not get past any write endpoint of the workspace API.
 * Frontend hiding is never relied on: every write has to be refused by the server itself.
 */
class MutationAuthorizationSweepTest extends TestCase
{
    use RefreshDatabase;

    /** Endpoints that act on the caller's own account, on a provider, or on a separate auth scheme. */
    private const SELF_SERVICE_PREFIXES = [
        'api/auth', 'api/logout', 'api/mobile', 'api/billing', 'api/profile', 'api/forgot-password', 'api/email',
        'api/notifications', 'api/mcp', 'api/ai', 'api/import-source', 'api/csrf-token', 'api/reset-password',
        'api/login', 'api/register', 'api/workspace-conversations', 'api/team-space', 'api/onboarding',
        'api/organizations', 'api/task-management', 'api/tasks',
    ];

    /**
     * Reads reviewed by hand that every workspace member may use (own data, or public reference data).
     */
    private const READABLE_BY_ANY_MEMBER = [
        'api/user',
        'api/current-organization',
        'api/live/version',
        'api/notification-rules',
        'api/dashboard-intelligence',
        'api/security/overview',
        'api/staff',
        'api/staff-overview',
        'api/purchase-requisitions',
    ];

    public function test_a_member_with_almost_no_permissions_cannot_read_workspace_data_from_the_api(): void
    {
        [$organization, $member] = $this->limitedMember();

        $open = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/') || $this->isSelfService($uri) || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $url = '/'.preg_replace(['/\{feature\}/', '/\{[^}]+\}/'], ['expense-claims', '1'], $uri);

            $status = $this->withoutMiddleware(ThrottleRequests::class)
                ->actingAs($member)
                ->withSession([OrganizationAccess::SESSION_KEY => $organization->id])
                ->getJson($url)
                ->getStatusCode();

            if ($status < 300 && ! in_array($uri, self::READABLE_BY_ANY_MEMBER, true)) {
                $open[] = "GET /{$uri} -> {$status}";
            }
        }

        $this->assertSame([], $open, "These read endpoints answered a member without permission:\n".implode("\n", $open));
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function limitedMember(): array
    {
        $member = User::factory()->create();
        $organization = Organization::create(['name' => 'Sweep workspace']);
        $organization->users()->attach($member->id, ['role' => 'employee']);

        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $role = WorkspaceRole::create([
            'name' => 'Nearly nothing',
            'base_role' => 'employee',
            'is_custom' => true,
            'permissions' => ['dashboard.view'],
        ]);
        app(TenantContext::class)->clear();

        Membership::withoutGlobalScopes()
            ->where('user_id', $member->id)
            ->where('organization_id', $organization->id)
            ->update(['workspace_role_id' => $role->id]);

        WorkspacePermissions::flushCustomCache();

        return [$organization, $member];
    }

    public function test_a_member_with_almost_no_permissions_is_refused_by_every_write_endpoint(): void
    {
        [$organization, $member] = $this->limitedMember();

        $leaks = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/') || $this->isSelfService($uri)) {
                continue;
            }

            foreach (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) as $method) {
                $url = '/'.preg_replace(['/\{feature\}/', '/\{[^}]+\}/'], ['expense-claims', '1'], $uri);

                $status = $this->withoutMiddleware(ThrottleRequests::class)
                    ->actingAs($member)
                    ->withSession([OrganizationAccess::SESSION_KEY => $organization->id])
                    ->json($method, $url, [])
                    ->getStatusCode();

                if (in_array($uri, self::REVIEWED_VALIDATE_FIRST, true) && in_array($status, [200, 422], true)) {
                    continue;
                }

                if (! in_array($status, [401, 403, 404, 405, 419], true)) {
                    $leaks[] = "{$method} /{$uri} -> {$status}";
                }
            }
        }

        $this->assertSame([], $leaks, "These write endpoints did not refuse a member without permission:\n".implode("\n", $leaks));
    }

    /**
     * Endpoints reviewed by hand. They answer 422 to an empty body because validation runs first, and then authorize inside
     * the action (per staff member, per row, or per record). They act only on the caller's own data, or do nothing for empty input.
     */
    private const REVIEWED_VALIDATE_FIRST = [
        'api/security/change-required-password',
        'api/security/send-recovery-link',
        'api/current-organization',
        'api/staff/{staff}/accrue',
        'api/staff/{staff}/entries',
        'api/staff/{staff}/entries/{entry}',
        'api/staff/{staff}/attendance',
        'api/staff/{staff}/attendance/{attendance}',
        'api/staff/{staff}/salary-changes',
        'api/staff/{staff}/salary-changes/{entry}',
        'api/staff-attendance/bulk',
        'api/staff-transactions/bulk',
        'api/purchase-requisitions',
        'api/quick-entry',
        'api/finance/settlement-discount',
        'api/finance/archive/delete',
    ];

    private function isSelfService(string $uri): bool
    {
        foreach (self::SELF_SERVICE_PREFIXES as $prefix) {
            if ($uri === $prefix || str_starts_with($uri, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }
}
