<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pins the MCP admin endpoints: settings, keys, approvals, connections, custom tools and workflows.
 */
class McpManagementEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->organization = Organization::create(['name' => 'Mcp Co']);
        $this->owner = $this->signInAs('owner');
    }

    private function signInAs(string $role): User
    {
        $user = User::factory()->create();
        $this->organization->users()->attach($user->id, ['role' => $role]);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);

        return $user;
    }

    public function test_settings_and_dashboard_round_trip(): void
    {
        $this->getJson('/api/mcp/dashboard')->assertOk()->assertJsonPath('settings.enabled', true)->assertJsonPath('can_admin', true);

        $this->putJson('/api/mcp/settings', ['enabled' => true, 'allow_partner_tokens' => true, 'require_approval_for_financial_writes' => false, 'enabled_capabilities' => ['business.morning_brief', 'business.morning_brief']])->assertOk();
        $this->putJson('/api/mcp/settings', ['enabled' => 'x'])->assertUnprocessable();

        $this->getJson('/api/mcp/dashboard')->assertOk()
            ->assertJsonPath('settings.allow_partner_tokens', 1)
            ->assertJsonPath('settings.enabled_capabilities', ['business.morning_brief']);
    }

    public function test_keys_enforce_partner_access_and_scopes_and_can_be_revoked(): void
    {
        $key = ['name' => 'Agent key', 'kind' => 'agent', 'mode' => 'read', 'scopes' => ['business.morning_brief']];

        $created = $this->postJson('/api/mcp/tokens', $key)->assertCreated()->assertJsonStructure(['token', 'record' => ['id', 'token_prefix']]);
        $this->assertArrayNotHasKey('token_hash', $created->json('record'));

        $this->postJson('/api/mcp/tokens', [...$key, 'kind' => 'partner'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->postJson('/api/mcp/tokens', [...$key, 'scopes' => ['nope.tool']])->assertUnprocessable()->assertJsonValidationErrors('scopes');

        $this->deleteJson('/api/mcp/tokens/'.$created->json('record.id'))->assertOk();
        $this->deleteJson('/api/mcp/tokens/999999')->assertNotFound();
    }

    public function test_connections_reject_local_urls_and_keep_secrets_out_of_the_dashboard(): void
    {
        $connection = ['name' => 'CRM', 'provider' => 'custom', 'endpoint_url' => 'https://api.example.com/mcp', 'secret' => 'top-secret', 'status' => 'active'];

        $this->postJson('/api/mcp/connections', [...$connection, 'endpoint_url' => 'https://localhost/mcp'])->assertUnprocessable()->assertJsonValidationErrors('endpoint_url');
        $this->postJson('/api/mcp/connections', [...$connection, 'endpoint_url' => 'https://10.0.0.1/mcp'])->assertUnprocessable();

        $id = $this->postJson('/api/mcp/connections', $connection)->assertCreated()->json('id');
        $this->putJson("/api/mcp/connections/{$id}", [...$connection, 'name' => 'CRM 2', 'secret' => ''])->assertOk();
        $this->putJson('/api/mcp/connections/999999', $connection)->assertNotFound();

        $this->assertSame('CRM 2', DB::table('mcp_connections')->where('id', $id)->value('name'));
        $this->assertNotNull(DB::table('mcp_connections')->where('id', $id)->value('secret_encrypted'));
        $this->assertStringNotContainsString('secret_encrypted', $this->getJson('/api/mcp/dashboard')->assertOk()->getContent());

        $this->deleteJson("/api/mcp/connections/{$id}")->assertOk();
        $this->deleteJson("/api/mcp/connections/{$id}")->assertNotFound();
    }

    public function test_custom_tools_need_unique_slugs_and_keep_headers_when_omitted(): void
    {
        $tool = ['name' => 'Lookup', 'slug' => 'lookup', 'endpoint_url' => 'https://api.example.com/lookup', 'http_method' => 'GET', 'headers' => ['X-Key' => 'abc'], 'approval_required' => false, 'enabled' => true];

        $id = $this->postJson('/api/mcp/custom-tools', $tool)->assertCreated()->assertJsonPath('tool_name', 'custom.lookup')->json('id');
        $this->postJson('/api/mcp/custom-tools', $tool)->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson('/api/mcp/custom-tools', [...$tool, 'slug' => 'Bad Slug'])->assertUnprocessable();

        $stored = DB::table('mcp_custom_tools')->where('id', $id)->value('headers_encrypted');
        $this->putJson("/api/mcp/custom-tools/{$id}", [...$tool, 'headers' => [], 'name' => 'Lookup 2'])->assertOk();
        $this->assertSame($stored, DB::table('mcp_custom_tools')->where('id', $id)->value('headers_encrypted'));

        $this->deleteJson("/api/mcp/custom-tools/{$id}")->assertOk();
        $this->deleteJson("/api/mcp/custom-tools/{$id}")->assertNotFound();
    }

    public function test_workflows_can_be_saved_run_and_deleted(): void
    {
        $workflow = ['name' => 'Daily', 'trigger_type' => 'manual', 'steps' => [['tool' => 'business.morning_brief']], 'enabled' => true];

        $id = $this->postJson('/api/mcp/workflows', $workflow)->assertCreated()->json('id');
        $this->postJson('/api/mcp/workflows', [...$workflow, 'steps' => []])->assertUnprocessable();

        $this->postJson("/api/mcp/workflows/{$id}/run")->assertOk()->assertJsonPath('results.0.tool', 'business.morning_brief');
        $this->assertNotNull(DB::table('mcp_workflows')->where('id', $id)->value('last_run_at'));

        $this->putJson("/api/mcp/workflows/{$id}", [...$workflow, 'enabled' => false])->assertOk();
        $this->postJson("/api/mcp/workflows/{$id}/run")->assertNotFound();

        $this->deleteJson("/api/mcp/workflows/{$id}")->assertOk();
        $this->deleteJson("/api/mcp/workflows/{$id}")->assertNotFound();
    }

    public function test_approvals_can_be_rejected_once_and_expired_ones_cannot_be_approved(): void
    {
        $approval = fn (array $extra = []): int => DB::table('mcp_approvals')->insertGetId([...[
            'organization_id' => $this->organization->id, 'capability' => 'business.morning_brief', 'input' => '{}', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ], ...$extra]);

        $id = $approval();
        $this->postJson("/api/mcp/approvals/{$id}/reject", ['note' => 'No'])->assertOk();
        $this->assertSame('rejected', DB::table('mcp_approvals')->where('id', $id)->value('status'));
        $this->postJson("/api/mcp/approvals/{$id}/reject")->assertNotFound();

        $expired = $approval(['expires_at' => now()->subMinute()]);
        $this->postJson("/api/mcp/approvals/{$expired}/approve")->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->assertSame('expired', DB::table('mcp_approvals')->where('id', $expired)->value('status'));

        $this->postJson('/api/mcp/approvals/999999/approve')->assertNotFound();
    }

    public function test_only_admins_can_manage_mcp(): void
    {
        $this->signInAs('employee');

        $this->putJson('/api/mcp/settings', ['enabled' => true, 'allow_partner_tokens' => false, 'require_approval_for_financial_writes' => true])->assertForbidden();
        $this->postJson('/api/mcp/tokens', ['name' => 'x', 'kind' => 'agent', 'mode' => 'read', 'scopes' => ['*']])->assertForbidden();
        $this->postJson('/api/mcp/approvals/1/reject')->assertForbidden();
    }
}
