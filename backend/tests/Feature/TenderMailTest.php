<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Notifications\TenderSupplierInvitation;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TenderMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_mail_is_opt_in_recipient_confirmed_and_rotates_private_link_with_rate_limits(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp', 'app.url' => 'https://example.test']);
        [$owner, $organization] = $this->workspace();
        $api = '/api/procurement/tenders';
        $supplier = $this->postJson('/api/parties', ['type' => 'company', 'company_name' => 'Synthetic supplier', 'roles' => ['supplier'], 'email' => 'supplier@example.test'])->assertCreated()->json('data.id');
        $id = $this->postJson($api, [
            'type' => 'rfq', 'title' => 'Synthetic machines', 'requirements' => 'Equipment',
            'deadline' => today()->addDays(2)->toDateString(), 'sealed' => true,
            'items' => [['description' => 'Machine', 'quantity' => '1']],
            'weights' => ['price' => 40, 'technical' => 30, 'delivery' => 20, 'warranty' => 10],
        ])->assertCreated()->json('data.id');
        $path = $api.'/'.$id;
        $old = $this->postJson($path.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $invitation = DB::table('procurement_tender_invitations')->where('tender_id', $id)->value('id');
        $send = $path.'/mail/recipients/'.$invitation;
        $payload = ['kind' => 'invitation', 'language' => 'ar', 'confirmed_email' => 'supplier@example.test', 'replace_link' => true];
        $this->getJson($api.'/mail/settings')->assertOk()->assertJsonPath('enabled', false);
        $this->postJson($send, $payload)->assertUnprocessable();
        $this->patchJson($api.'/mail/settings', ['enabled' => true])->assertOk()->assertJsonPath('enabled', true);
        $this->postJson($send, $payload)->assertUnprocessable();
        $this->postJson($path.'/publish')->assertOk();
        $this->getJson($path.'/mail/recipients')->assertOk()->assertJsonPath('data.0.email', 'supplier@example.test');
        $this->postJson($send, [...$payload, 'confirmed_email' => 'wrong@example.test'])->assertUnprocessable();
        $this->postJson($send, [...$payload, 'replace_link' => false])->assertUnprocessable();
        config(['mail.default' => 'failover']);
        $this->postJson($send, $payload)->assertUnprocessable();
        Notification::assertNothingSent();
        config(['mail.default' => 'smtp']);
        $this->postJson($send, $payload)->assertOk()->assertJsonPath('status', 'transport_accepted')->assertJsonPath('previous_link_invalidated', true);
        $new = null;
        Notification::assertSentOnDemand(TenderSupplierInvitation::class, function ($notice, $channels, $notifiable) use (&$new): bool {
            $new = $notice->invitationUrl;

            return $notice->language === 'ar' && $notifiable->routes['mail'] === 'supplier@example.test' && in_array('mail', $channels, true);
        });
        $this->assertStringStartsWith('https://example.test/supplier-tender/', $new);
        $this->assertDatabaseHas('procurement_tender_invitations', ['id' => $invitation, 'token_hash' => hash('sha256', basename($new))]);
        $this->get(parse_url($old, PHP_URL_PATH))->assertNotFound();
        $this->get(parse_url($new, PHP_URL_PATH))->assertOk();
        $this->postJson($send, [...$payload, 'kind' => 'reminder'])->assertStatus(429);
        $this->assertDatabaseHas('procurement_tender_mail_attempts', ['organization_id' => $organization->id, 'invitation_id' => $invitation, 'actor_id' => $owner->id, 'status' => 'transport_accepted']);
        $this->travel(16)->minutes();
        $this->postJson($send, [...$payload, 'kind' => 'reminder'])->assertOk();
        $this->get(parse_url($new, PHP_URL_PATH))->assertNotFound();
        $this->assertDatabaseCount('procurement_tender_mail_attempts', 2);
        $this->patchJson($api.'/mail/settings', ['enabled' => false])->assertOk();
        $this->travel(16)->minutes();
        $this->postJson($send, $payload)->assertUnprocessable();
        $this->assertDatabaseCount('procurement_tender_mail_attempts', 2);
        [$other, $otherOrganization] = $this->workspace();
        $this->patchJson($api.'/mail/settings', ['enabled' => true])->assertOk();
        $this->getJson($path.'/mail/recipients')->assertNotFound();
        $this->postJson($send, $payload)->assertNotFound();
        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->patchJson($api.'/mail/settings', ['enabled' => true])->assertForbidden();
        $this->getJson($path.'/mail/recipients')->assertForbidden();
        $this->postJson($send, $payload)->assertForbidden();
    }

    private function workspace(): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => fake()->company()]);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        return [$user, $organization];
    }
}
