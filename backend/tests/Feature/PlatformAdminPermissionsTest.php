<?php

namespace Tests\Feature;

use App\Models\BillingAccount;
use App\Models\MarketingContactMessage;
use App\Models\Organization;
use App\Models\User;
use App\Services\Platform\PlatformAdminFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(?array $permissions, string $role = User::PLATFORM_ROLE_ADMIN): User
    {
        $user = User::factory()->create();
        $user->forceFill(['platform_role' => $role, 'platform_permissions' => $permissions])->save();

        return $user;
    }

    public function test_configured_email_without_a_persisted_admin_role_cannot_access_admin(): void
    {
        $user = User::factory()->create();
        config(['platform_admin.emails' => [$user->email]]);

        $this->actingAs($user)->get('/admin/team')->assertForbidden();
    }

    public function test_unverified_platform_admin_cannot_access_admin(): void
    {
        $admin = $this->admin(null);
        $admin->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($admin)->get('/admin/team')->assertForbidden();
    }

    public function test_admin_without_restrictions_keeps_full_access(): void
    {
        $this->actingAs($this->admin(null))->get('/admin/team')->assertOk();
    }

    public function test_organizations_list_preserves_recent_workspace_order_and_billing_details(): void
    {
        for ($index = 0; $index <= 100; $index++) {
            $organization = Organization::create(['name' => 'Workspace '.$index]);
        }

        BillingAccount::query()->create([
            'organization_id' => $organization->id,
            'billing_source' => 'manual',
            'plan_key' => 'starter',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin(null))->get('/admin/organizations')->assertOk()->assertInertia(
            fn ($page) => $page->component('Admin/Platform')
                ->has('organizations', 100)
                ->where('organizations.0.name', 'Workspace 100')
                ->where('organizations.0.plan', 'starter')
                ->where('organizations.0.subscription_status', 'active')
                ->where('organizations.99.name', 'Workspace 1'),
        );
    }

    public function test_restricted_admin_only_opens_allowed_sections(): void
    {
        $marketing = $this->admin(['overview', 'contacts']);

        $this->actingAs($marketing)->get('/admin/team')->assertForbidden();
        $this->actingAs($marketing)->get('/admin/manual-payments')->assertForbidden();
        $this->actingAs($marketing)->get('/admin/restore')->assertForbidden();
        $this->actingAs($marketing)->putJson('/admin/settings/team-defaults', [])->assertForbidden();
        $this->actingAs($marketing)->get('/admin/contacts')->assertOk();
    }

    public function test_a_blocked_section_page_redirects_to_an_allowed_one(): void
    {
        $this->actingAs($this->admin(['contacts']))->get('/admin/users')->assertRedirect('/admin/contacts');
    }

    public function test_feed_and_counts_hide_events_from_sections_the_admin_cannot_open(): void
    {
        MarketingContactMessage::query()->create([
            'name' => 'Visitor', 'email' => 'v@example.test', 'subject' => 'Hi', 'message' => 'Hello', 'status' => 'new',
        ]);
        $feed = app(PlatformAdminFeed::class);

        $withContacts = $this->admin(['overview', 'contacts']);
        $withoutContacts = $this->admin(['overview', 'team']);

        $this->assertTrue(collect($feed->events(60, $withContacts))->pluck('type')->contains('contact_message'));
        $this->assertFalse(collect($feed->events(60, $withoutContacts))->pluck('type')->contains('contact_message'));
        $this->actingAs($withoutContacts)->getJson('/admin/counts')->assertJsonPath('contacts', 0);
        $this->actingAs($withContacts)->getJson('/admin/counts')->assertJsonPath('contacts', 1);
    }

    public function test_super_admin_applies_a_preset_and_it_is_audited(): void
    {
        $super = $this->admin(null, User::PLATFORM_ROLE_SUPER_ADMIN);
        $target = $this->admin(null);

        $this->actingAs($super)->putJson("/admin/admins/{$target->id}/access", ['preset' => 'marketing'])
            ->assertOk()->assertJsonPath('admin.preset', 'marketing');

        $this->assertSame(config('platform_roles.presets.marketing'), $target->fresh()->platform_permissions);
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'admin.access_changed', 'subject' => $target->email]);

        $this->actingAs($super)->putJson("/admin/admins/{$target->id}/access", ['preset' => 'full'])->assertOk();
        $this->assertNull($target->fresh()->platform_permissions);
    }

    public function test_restricted_admin_cannot_change_access_and_super_admin_cannot_be_restricted(): void
    {
        $restricted = $this->admin(['overview']);
        $super = $this->admin(null, User::PLATFORM_ROLE_SUPER_ADMIN);

        $this->actingAs($restricted)->putJson("/admin/admins/{$restricted->id}/access", ['preset' => 'full'])->assertForbidden();
        $this->actingAs($super)->putJson("/admin/admins/{$super->id}/access", ['preset' => 'marketing'])->assertStatus(422);
    }

    public function test_super_admin_is_never_restricted_by_stored_permissions(): void
    {
        $this->actingAs($this->admin(['overview'], User::PLATFORM_ROLE_SUPER_ADMIN))->get('/admin/team')->assertOk();
    }
}
