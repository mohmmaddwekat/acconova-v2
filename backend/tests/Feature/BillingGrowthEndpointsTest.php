<?php

namespace Tests\Feature;

use App\Models\BillingInvoice;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pins the validation, permissions and responses of the billing growth
 * endpoints that the engine tests do not exercise.
 */
class BillingGrowthEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_spend_cap_referral_and_offer_redemption(): void
    {
        [$owner, $organization] = $this->workspace('owner');
        $this->getJson('/api/billing/growth')->assertOk();

        $this->putJson('/api/billing/growth/spend-cap', ['amount_minor' => 25000, 'currency' => 'usd'])
            ->assertOk()->assertExactJson(['ok' => true]);
        $this->assertDatabaseHas('billing_growth_profiles', [
            'organization_id' => $organization->id,
            'monthly_spend_cap_minor' => 25000,
            'spend_cap_currency' => 'USD',
        ]);
        $this->putJson('/api/billing/growth/spend-cap', ['currency' => 'USD'])->assertOk();
        $this->assertNull(DB::table('billing_growth_profiles')->where('organization_id', $organization->id)->value('monthly_spend_cap_minor'));

        $code = $this->postJson('/api/billing/growth/referrals', ['email' => 'friend@example.test'])
            ->assertOk()->json('data.code');
        $this->assertMatchesRegularExpression('/^ACN-[A-Z0-9]{8}$/', $code);
        $this->assertDatabaseHas('billing_growth_referrals', [
            'organization_id' => $organization->id, 'code' => $code, 'referred_email' => 'friend@example.test', 'status' => 'invited',
        ]);

        $this->postJson('/api/billing/growth/offers/redeem', ['code' => 'NOPE'])
            ->assertStatus(422)->assertJsonPath('data.redeemed', false);
    }

    public function test_invalid_input_is_rejected_before_any_billing_action(): void
    {
        $this->workspace('owner');

        $this->postJson('/api/billing/growth/cancel', ['reason' => 'because'])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson('/api/billing/growth/pause', ['days' => 45])->assertStatus(422)->assertJsonValidationErrors('days');
        $this->putJson('/api/billing/growth/spend-cap', ['amount_minor' => -1, 'currency' => 'US'])
            ->assertStatus(422)->assertJsonValidationErrors(['amount_minor', 'currency']);
        $this->postJson('/api/billing/growth/referrals', ['email' => 'not-an-email'])->assertStatus(422);
        $this->postJson('/api/billing/growth/offers/redeem', [])->assertStatus(422);
        $this->postJson('/api/billing/addons/purchase', ['addon' => 'unknown'])->assertStatus(422);
        $this->putJson('/api/billing/payment-method', ['method' => 'cheque'])->assertStatus(422);
        $this->postJson('/api/billing/ai-credits/checkout', ['amount_minor' => 5, 'auto_recharge' => true, 'threshold_tokens' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('amount_minor');
    }

    public function test_a_member_without_manage_permission_cannot_change_billing(): void
    {
        $this->workspace('employee');

        $this->postJson('/api/billing/growth/cancel', ['reason' => 'other'])->assertForbidden();
        $this->postJson('/api/billing/growth/pause', ['days' => 30])->assertForbidden();
        $this->putJson('/api/billing/growth/spend-cap', ['currency' => 'USD'])->assertForbidden();
        $this->postJson('/api/billing/growth/referrals', [])->assertForbidden();
        $this->postJson('/api/billing/growth/offers/redeem', ['code' => 'X'])->assertForbidden();
        $this->postJson('/api/billing/growth/resume', [])->assertForbidden();
        $this->postJson('/api/billing/addons/purchase', ['addon' => 'seats'])->assertForbidden();
        $this->putJson('/api/billing/payment-method', ['method' => 'card'])->assertForbidden();
        $this->postJson('/api/billing/ai-credits/checkout', ['amount_minor' => 500, 'auto_recharge' => false, 'threshold_tokens' => 10])->assertForbidden();
    }

    public function test_invoice_page_is_escaped_locked_down_and_limited_to_the_workspace(): void
    {
        [, $organization] = $this->workspace('owner');
        $invoice = $this->invoice($organization, '<b>INV-1</b>');
        $other = Organization::create(['name' => 'Other workspace']);
        $foreign = $this->invoice($other, 'INV-FOREIGN');

        $response = $this->get("/app/billing/invoices/{$invoice->id}")->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $response->assertSee('&lt;b&gt;INV-1&lt;/b&gt;', false);
        $response->assertDontSee('<b>INV-1</b>', false);
        $response->assertSee('USD 12.50', false);
        $response->assertSee('USD 5.00', false);

        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'none'", $policy);
        preg_match("/script-src 'nonce-([^']+)'/", $policy, $matches);
        $response->assertSee('<script nonce="'.$matches[1].'">', false);

        $this->get("/app/billing/invoices/{$foreign->id}")->assertNotFound();
    }

    private function invoice(Organization $organization, string $number): BillingInvoice
    {
        return BillingInvoice::forceCreate([
            'organization_id' => $organization->id,
            'provider_invoice_id' => 'in_'.md5($number),
            'number' => $number,
            'status' => 'open',
            'currency' => 'usd',
            'amount_due_minor' => 1250,
            'amount_paid_minor' => 500,
        ]);
    }

    /** @return array{0: User, 1: Organization} */
    private function workspace(string $role): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Billing growth workspace']);
        $organization->users()->attach($user->id, ['role' => $role]);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        return [$user, $organization];
    }
}
