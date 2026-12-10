<?php

namespace Tests\Feature;

use App\Models\MarketingContactMessage;
use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\PlatformAdminFeed;
use App\Services\Platform\PlatformAnnouncement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminActivityTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN])->save();

        return $admin;
    }

    public function test_feed_lists_platform_events_and_tracks_what_an_admin_has_seen(): void
    {
        $admin = $this->platformAdmin();
        Organization::create(['name' => 'Fresh Workspace']);
        MarketingContactMessage::query()->create([
            'name' => 'Visitor', 'email' => 'v@example.test', 'subject' => 'Pricing', 'message' => 'Hi', 'status' => 'new',
        ]);
        $feed = app(PlatformAdminFeed::class);

        $types = collect($feed->events())->pluck('type');
        $this->assertTrue($types->contains('organization_created'));
        $this->assertTrue($types->contains('contact_message'));
        $this->assertTrue($types->contains('user_registered'));
        $this->assertGreaterThanOrEqual(3, $feed->unreadCount($admin));

        $this->actingAs($admin)->postJson('/admin/notifications/read')->assertOk();

        $this->assertSame(0, $feed->unreadCount($admin->fresh()));
        $this->travel(1)->minutes();
        Organization::create(['name' => 'Another Workspace']);
        $this->assertSame(1, $feed->unreadCount($admin->fresh()));
    }

    public function test_notification_endpoints_are_for_platform_admins_only(): void
    {
        $this->actingAs($this->platformAdmin())->getJson('/admin/notifications/recent')->assertOk()->assertJsonStructure(['events', 'seen_at']);

        $this->actingAs(User::factory()->create())->getJson('/admin/notifications/recent')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/notifications')->assertForbidden();
    }

    public function test_announcement_is_published_audited_and_shared_until_it_expires(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->putJson('/admin/settings/announcement', [
            'enabled' => true,
            'message_ar' => 'صيانة الليلة',
            'message_en' => 'Maintenance tonight',
            'level' => 'warning',
            'expires_at' => now()->addDay()->toIso8601String(),
        ])->assertOk();

        $active = PlatformAnnouncement::active();
        $this->assertSame('Maintenance tonight', $active['message_en']);
        $this->assertSame('warning', $active['level']);
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'announcement.published', 'user_id' => $admin->id]);

        $this->travel(2)->days();
        $this->assertNull(PlatformAnnouncement::active());
    }

    public function test_an_active_announcement_needs_a_message(): void
    {
        $this->actingAs($this->platformAdmin())->putJson('/admin/settings/announcement', [
            'enabled' => true,
            'level' => 'info',
        ])->assertStatus(422);

        $this->assertNull(PlatformAnnouncement::active());
    }

    public function test_team_defaults_are_saved_and_used_by_the_team_page(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->putJson('/admin/settings/team-defaults', [
            'commission_rate' => 15,
            'commission_months' => 6,
            'currency' => 'ils',
        ])->assertOk()->assertJsonPath('defaults.currency', 'ILS');

        $this->actingAs($admin)->get('/admin/team')->assertOk()->assertInertia(
            fn ($page) => $page->where('defaults.commission_rate', '15')->where('defaults.currency', 'ILS'),
        );
    }

    public function test_sensitive_admin_actions_are_written_to_the_audit_log(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => User::PLATFORM_ROLE_SUPER_ADMIN])->save();
        $candidate = User::factory()->create();

        $this->actingAs($admin)->postJson('/admin/admins', ['user_id' => $candidate->id])->assertOk();

        $log = PlatformAuditLog::query()->where('action', 'admin.added')->sole();
        $this->assertSame($candidate->email, $log->subject);
        $this->assertSame($admin->id, $log->user_id);
    }
}
