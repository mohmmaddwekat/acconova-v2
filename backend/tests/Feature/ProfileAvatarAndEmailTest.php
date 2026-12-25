<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ProfileEmailChangeNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAvatarAndEmailTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_uploading_an_avatar_replaces_and_deletes_the_previous_file(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $first = $this->actingAs($user)->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('first.png', 100, 100),
        ])->assertOk();

        $this->assertNotNull($first->json('avatar_url'));
        $firstPath = $user->fresh()->avatar_path;
        Storage::disk('local')->assertExists($firstPath);

        $this->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('second.png', 100, 100),
        ])->assertOk();

        $secondPath = $user->fresh()->avatar_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);
        $this->get('/api/profile/avatar')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_avatar_must_be_a_small_image(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
        ])->assertUnprocessable();

        $this->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('big.png', 100, 100)->size(3000),
        ])->assertUnprocessable();

        $this->assertNull($user->fresh()->avatar_path);
    }

    public function test_avatar_is_not_found_before_one_is_uploaded(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/profile/avatar')->assertNotFound();
    }

    public function test_email_change_stores_the_pending_address_and_mails_a_signed_link_to_it(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/profile/email', [
            'current_password' => 'password',
            'email' => '  New.Address@Example.com ',
        ])->assertOk()->assertJsonPath('saved', true);

        $this->assertSame('new.address@example.com', $user->fresh()->pending_email);
        $this->assertNotSame('new.address@example.com', $user->fresh()->email);
        Notification::assertSentOnDemand(
            ProfileEmailChangeNotification::class,
            fn (ProfileEmailChangeNotification $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'new.address@example.com'
                && str_contains($notification->url, 'signature='),
        );
    }

    public function test_email_change_requires_the_current_password_and_an_unused_address(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $taken = User::factory()->create();

        $this->actingAs($user)->postJson('/api/profile/email', [
            'current_password' => 'wrong-password',
            'email' => 'free@example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->postJson('/api/profile/email', [
            'current_password' => 'password',
            'email' => $taken->email,
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertNull($user->fresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_the_signed_link_confirms_the_new_address(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/profile/email', [
            'current_password' => 'password',
            'email' => 'confirmed@example.com',
        ])->assertOk();

        $this->get($this->sentConfirmationUrl())->assertRedirect(route('app.profile'));

        $user->refresh();
        $this->assertSame('confirmed@example.com', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_the_confirmation_link_is_useless_to_another_account_or_when_unsigned(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->postJson('/api/profile/email', [
            'current_password' => 'password',
            'email' => 'confirmed@example.com',
        ])->assertOk();
        $url = $this->sentConfirmationUrl();

        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($user)->get(strtok($url, '?').'?user='.$user->id.'&email=confirmed@example.com')->assertForbidden();

        $this->assertNotSame('confirmed@example.com', $user->fresh()->email);
        $this->assertNotSame('confirmed@example.com', $other->fresh()->email);
    }

    private function sentConfirmationUrl(): string
    {
        $url = null;

        Notification::assertSentOnDemand(
            ProfileEmailChangeNotification::class,
            function (ProfileEmailChangeNotification $notification) use (&$url): bool {
                $url = $notification->url;

                return true;
            },
        );

        return $url;
    }
}
