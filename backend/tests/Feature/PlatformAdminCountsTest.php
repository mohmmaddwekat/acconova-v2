<?php

namespace Tests\Feature;

use App\Models\MarketingContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_receives_pending_counters(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN])->save();

        $this->actingAs($admin)
            ->getJson('/admin/counts')
            ->assertOk()
            ->assertJsonPath('manual_payments', 0)
            ->assertJsonPath('contacts', 0)
            ->assertJsonStructure(['notifications']);
    }

    public function test_only_unhandled_contact_messages_are_counted(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN])->save();

        foreach (['new', 'new', 'read', 'resolved'] as $status) {
            MarketingContactMessage::query()->create([
                'name' => 'Visitor',
                'email' => 'visitor@example.test',
                'subject' => 'Hello',
                'message' => 'Question about pricing',
                'status' => $status,
            ]);
        }

        $this->actingAs($admin)
            ->getJson('/admin/counts')
            ->assertOk()
            ->assertJsonPath('contacts', 2);
    }

    public function test_regular_users_and_guests_cannot_read_platform_counters(): void
    {
        $this->getJson('/admin/counts')->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->getJson('/admin/counts')
            ->assertForbidden();
    }
}
