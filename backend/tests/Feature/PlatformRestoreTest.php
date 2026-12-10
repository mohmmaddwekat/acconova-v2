<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformRestoreTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN])->save();

        return $admin;
    }

    public function test_platform_admin_restores_a_deleted_workspace(): void
    {
        $organization = Organization::create(['name' => 'Deleted Co']);
        $organization->delete();

        $this->actingAs($this->platformAdmin())
            ->postJson("/admin/restore/organizations/{$organization->id}")
            ->assertOk();

        $this->assertNull($organization->fresh()->deleted_at);
    }

    public function test_active_workspaces_cannot_be_restored_and_regular_users_are_blocked(): void
    {
        $organization = Organization::create(['name' => 'Live Co']);

        $this->actingAs($this->platformAdmin())
            ->postJson("/admin/restore/organizations/{$organization->id}")
            ->assertNotFound();

        $this->actingAs(User::factory()->create())
            ->postJson("/admin/restore/organizations/{$organization->id}")
            ->assertForbidden();
    }
}
