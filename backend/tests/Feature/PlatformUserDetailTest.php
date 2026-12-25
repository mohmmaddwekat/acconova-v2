<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlatformUserDetailTest extends TestCase
{
    use RefreshDatabase;

    private function admin(?array $permissions = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN, 'platform_permissions' => $permissions])->save();

        return $user;
    }

    public function test_detail_page_shows_workspaces_login_history_and_locations(): void
    {
        Http::fake(['ipwho.is/*' => Http::response(['success' => true, 'country_code' => 'JO', 'country' => 'Jordan', 'city' => 'Amman', 'connection' => ['isp' => 'Orange']])]);

        $subject = User::factory()->create();
        $organization = Organization::create(['name' => 'Detail Co']);
        $organization->users()->attach($subject->id, ['role' => 'owner']);
        DB::table('user_login_events')->insert(['user_id' => $subject->id, 'ip' => '8.8.8.8', 'user_agent' => 'Mozilla Chrome/120', 'channel' => 'web', 'created_at' => now()]);
        DB::table('user_login_events')->insert(['user_id' => $subject->id, 'ip' => '127.0.0.1', 'user_agent' => null, 'channel' => 'web', 'created_at' => now()]);

        $this->actingAs($this->admin())->get("/admin/users/{$subject->id}")->assertOk()->assertInertia(
            fn ($page) => $page->component('Admin/UserDetail')
                ->where('subject.email', $subject->email)
                ->where('organizations.0.name', 'Detail Co')
                ->where('organizations.0.role', 'owner')
                ->has('logins', 2)
                ->where('first_login.ip', '8.8.8.8')
                ->where('logins.1.location.city', 'Amman'),
        );

        $this->assertDatabaseHas('ip_locations', ['ip' => '8.8.8.8', 'country_code' => 'JO']);
        $this->assertDatabaseMissing('ip_locations', ['ip' => '127.0.0.1']);
    }

    public function test_logging_in_records_the_ip_once_per_window(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret-pass-123'])->assertOk();
        $this->assertSame(1, DB::table('user_login_events')->where('user_id', $user->id)->count());
    }

    public function test_banning_signs_the_user_out_blocks_login_and_can_be_lifted(): void
    {
        $subject = User::factory()->create(['password' => 'secret-pass-123']);
        $admin = $this->admin();
        $organization = Organization::create(['name' => 'MCP workspace']);
        $organization->users()->attach($subject->id, ['role' => 'owner']);
        $token = app(McpTokenService::class)->create($organization->id, $subject->id, [
            'name' => 'MCP key',
            'kind' => 'agent',
            'mode' => 'read',
            'scopes' => ['*'],
        ]);

        $this->actingAs($admin)->postJson("/admin/users/{$subject->id}/ban", ['reason' => 'Chargeback abuse'])->assertOk();
        $this->assertNotNull($subject->fresh()->banned_at);
        $this->assertNotNull(DB::table('mcp_access_tokens')->where('id', $token['record']->id)->value('revoked_at'));
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'user.banned', 'subject' => $subject->email]);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $subject->email, 'password' => 'secret-pass-123'])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->actingAs($subject->fresh())->getJson('/api/user')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->postJson("/admin/users/{$subject->id}/unban")->assertOk();
        $this->assertNull($subject->fresh()->banned_at);
    }

    public function test_admins_and_yourself_cannot_be_banned_and_permission_is_enforced(): void
    {
        $admin = $this->admin();
        $other = $this->admin();

        $this->actingAs($admin)->postJson("/admin/users/{$other->id}/ban", ['reason' => 'nope nope'])->assertStatus(422);
        $this->actingAs($admin)->postJson("/admin/users/{$admin->id}/ban", ['reason' => 'nope nope'])->assertStatus(422);

        $subject = User::factory()->create();
        $this->actingAs($this->admin(['overview', 'contacts']))->get("/admin/users/{$subject->id}")->assertForbidden();
        $this->actingAs($admin)->postJson("/admin/users/{$subject->id}/ban", [])->assertStatus(422);
    }

    public function test_sign_out_removes_sessions(): void
    {
        $subject = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $subject->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin())->postJson("/admin/users/{$subject->id}/sign-out")->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => 'abc']);
    }
}
