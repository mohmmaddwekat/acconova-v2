<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Department;
use App\Models\FinancialDocument;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Party;
use App\Models\PaymentPlan;
use App\Models\Product;
use App\Models\StaffMember;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkspaceRole;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Same idea as MutationAuthorizationSweepTest, but against records that really exist, so a route cannot hide behind a
 * 404 from route-model binding. A member with almost no permissions must still be refused by the server.
 */
class RecordEndpointAuthorizationSweepTest extends TestCase
{
    use RefreshDatabase;

    private const SKIPPED_PREFIXES = [
        'api/auth', 'api/logout', 'api/mobile', 'api/billing', 'api/profile', 'api/forgot-password', 'api/email',
        'api/notifications', 'api/mcp', 'api/ai', 'api/import-source', 'api/csrf-token', 'api/reset-password',
        'api/login', 'api/register', 'api/workspace-conversations', 'api/team-space', 'api/onboarding',
        'api/organizations', 'api/task-management', 'api/tasks', 'api/security', 'api/current-organization',
    ];

    /**
     * Reviewed by hand. Staff writes validate the body first and then authorize inside the action (canPay, canManage,
     * canRecordAttendance). Restore endpoints look for an archived record and answer 404 for a live one; they authorize
     * through the model policy. The production recipe is only defined for goods, so a service answers 404 before its gate.
     */
    private const REVIEWED = [
        'POST /api/staff/{staff}/accrue',
        'POST /api/staff/{staff}/attendance',
        'POST /api/staff/{staff}/entries',
        'POST /api/staff/{staff}/salary-changes',
        'POST /api/staff/{staff}/restore',
        'POST /api/parties/{party}/restore',
        'POST /api/products/{product}/restore',
        'GET /api/products/{product}/production-recipe',
    ];

    public function test_record_endpoints_refuse_a_member_without_permission(): void
    {
        $member = User::factory()->create();
        $organization = Organization::create(['name' => 'Record sweep workspace']);
        $organization->users()->attach($member->id, ['role' => 'employee']);

        $context = app(TenantContext::class);
        $context->set($organization, OrganizationRole::Owner);

        $role = WorkspaceRole::create([
            'name' => 'Nearly nothing',
            'base_role' => 'employee',
            'is_custom' => true,
            'permissions' => ['dashboard.view'],
        ]);

        $department = Department::create(['name' => 'Sweep department']);

        $ids = [
            'party' => Party::factory()->create()->id,
            'product' => Product::factory()->create()->id,
            'plan' => PaymentPlan::factory()->create()->id,
            'warehouse' => Warehouse::create(['code' => 'WH-S', 'name' => 'Sweep', 'is_default' => true])->id,
            'staff' => StaffMember::create([
                'name' => 'Sweep employee', 'department_id' => $department->id, 'basis' => 'month', 'rate' => '1000',
                'monthly_allowance' => '0', 'currency' => 'ILS', 'started_on' => '2026-01-01', 'active' => true,
            ])->id,
            'document' => FinancialDocument::create([
                'kind' => 'sale_invoice', 'number' => 'S-SWEEP', 'status' => 'draft', 'issue_date' => '2026-05-10',
                'currency' => 'ILS', 'total' => '100', 'paid_total' => '0', 'balance_due' => '100', 'credit_total' => '0',
            ])->id,
        ];

        $context->clear();

        Membership::withoutGlobalScopes()
            ->where('user_id', $member->id)
            ->where('organization_id', $organization->id)
            ->update(['workspace_role_id' => $role->id]);

        WorkspacePermissions::flushCustomCache();

        $open = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/') || $this->skipped($uri)) {
                continue;
            }

            preg_match_all('/\{(\w+)\??\}/', $uri, $names);

            if ($names[1] === [] || array_diff($names[1], array_keys($ids)) !== []) {
                continue;
            }

            $url = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn (array $m): string => (string) $ids[$m[1]], $uri);

            foreach (array_intersect($route->methods(), ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']) as $method) {
                $status = $this->withoutMiddleware(ThrottleRequests::class)
                    ->actingAs($member)
                    ->withSession([OrganizationAccess::SESSION_KEY => $organization->id])
                    ->json($method, $url, [])
                    ->getStatusCode();

                if (! in_array($status, [401, 403, 405, 419], true) && ! in_array("{$method} /{$uri}", self::REVIEWED, true)) {
                    $open[] = "{$method} /{$uri} -> {$status}";
                }
            }
        }

        $this->assertSame([], $open, "These record endpoints did not refuse a member without permission:\n".implode("\n", $open));
    }

    private function skipped(string $uri): bool
    {
        foreach (self::SKIPPED_PREFIXES as $prefix) {
            if ($uri === $prefix || str_starts_with($uri, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }
}
