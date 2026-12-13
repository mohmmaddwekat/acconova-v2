<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_away_from_the_guide(): void
    {
        $this->get('/app/guide')->assertRedirect();
    }

    public function test_workspace_member_can_open_the_guide(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Guide workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)
            ->withSession([OrganizationAccess::SESSION_KEY => $organization->id])
            ->get('/app/guide')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Guide/Index'));
    }
}
