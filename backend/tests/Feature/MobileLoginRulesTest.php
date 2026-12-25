<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\PassportMobileClientSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\TestCase;

class MobileLoginRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(Passport::keyPath('oauth-private.key'))) {
            $this->artisan('passport:keys');
        }
        $this->seed(PassportMobileClientSeeder::class);
    }

    public function test_login_returns_token_user_organizations_and_stamps_the_login_time(): void
    {
        $user = $this->user(['last_login_at' => now()->subDay()]);
        $previous = $user->last_login_at;
        $organization = Organization::create(['name' => 'Mobile rules Co']);
        $organization->users()->attach($user->id, ['role' => 'owner']);

        $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'Secret-Passw0rd!'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user', 'organizations'])
            ->assertJsonPath('organizations.0.id', $organization->id)
            ->assertJsonPath('organizations.0.name', 'Mobile rules Co')
            ->assertJsonPath('organizations.0.role', 'owner');

        $user->refresh();
        $this->assertEquals($previous->timestamp, $user->previous_login_at->timestamp);
        $this->assertTrue($user->last_login_at->gt($previous));
    }

    public function test_wrong_password_unknown_email_banned_and_expired_temporary_password_are_rejected(): void
    {
        $user = $this->user();

        $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(422);
        $this->postJson('/api/mobile/login', ['email' => 'nobody@example.test', 'password' => 'Secret-Passw0rd!'])->assertStatus(422);

        $user->forceFill(['banned_at' => now()])->save();
        $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'Secret-Passw0rd!'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $user->forceFill(['banned_at' => null, 'must_change_password' => true, 'temporary_password_expires_at' => now()->subHour()])->save();
        $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'Secret-Passw0rd!'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
        $this->assertSame(0, DB::table('oauth_access_tokens')->count());
    }

    public function test_logout_revokes_the_token_and_user_returns_the_profile(): void
    {
        $user = $this->user();
        $token = $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => 'Secret-Passw0rd!'])->json('token');

        $this->withToken($token)->getJson('/api/mobile/user')->assertOk()->assertJsonPath('user.email', $user->email);
        $this->withToken($token)->postJson('/api/mobile/logout')->assertOk()->assertJsonPath('message', 'Logged out successfully.');
        $this->assertSame(1, DB::table('oauth_access_tokens')->where('revoked', true)->count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function user(array $attributes = []): User
    {
        return User::factory()->create(['password' => 'Secret-Passw0rd!', ...$attributes]);
    }
}
