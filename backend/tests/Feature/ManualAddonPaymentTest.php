<?php

namespace Tests\Feature;

use App\Models\BillingAccount;
use App\Models\BillingManualPayment;
use App\Models\Organization;
use App\Services\Billing\AiCreditService;
use App\Services\Billing\BillingAddonService;
use App\Services\Billing\BillingFlowException;
use App\Services\Billing\BillingGrowthService;
use App\Services\Billing\BillingPaymentPreference;
use App\Services\Billing\BillingPlanChangeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManualAddonPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function manualOrganization(): Organization
    {
        $organization = Organization::create(['name' => 'Manual Co']);

        BillingAccount::query()->create([
            'organization_id' => $organization->id,
            'billing_source' => 'manual',
            'status' => 'active',
            'plan_key' => 'starter',
            'billing_interval' => 'year',
            'current_period_end' => now()->addMonths(6),
        ]);

        return $organization;
    }

    public function test_raising_seats_on_manual_billing_opens_a_pending_request_and_changes_nothing_yet(): void
    {
        $organization = $this->manualOrganization();
        $service = app(BillingAddonService::class);

        $this->assertTrue($service->usesManualBilling($organization));

        $result = $service->requestManual($organization, 'extra_seats_5', 5);

        $this->assertTrue($result['pending']);
        $this->assertSame(5 * 2000, $result['amount_minor']);
        $this->assertSame([], $service->activeForOrganization($organization->id));
        $this->assertDatabaseHas('billing_manual_payments', [
            'organization_id' => $organization->id,
            'status' => 'pending',
            'addon_key' => 'extra_seats_5',
            'addon_quantity' => 5,
        ]);
    }

    public function test_approving_the_request_activates_the_seats_and_lowering_is_immediate(): void
    {
        $organization = $this->manualOrganization();
        $service = app(BillingAddonService::class);
        $service->requestManual($organization, 'extra_seats_5', 5);

        $service->applyManual(BillingManualPayment::query()->firstOrFail());

        $this->assertSame(5, $service->activeForOrganization($organization->id)['extra_seats_5']['quantity']);

        $result = $service->requestManual($organization, 'extra_seats_5', 2);

        $this->assertFalse($result['pending']);
        $this->assertSame(2, $service->activeForOrganization($organization->id)['extra_seats_5']['quantity']);
        $this->assertSame(0, DB::table('billing_manual_payments')->where('status', 'pending')->count());
    }

    public function test_ai_credits_on_manual_billing_wait_for_approval_and_are_added_once(): void
    {
        $organization = $this->manualOrganization();
        $service = app(AiCreditService::class);

        $result = $service->requestManual($organization, 1000);

        $this->assertTrue($result['pending']);
        $this->assertSame(500000, $result['tokens']);
        $this->assertSame(0, (int) DB::table('billing_ai_wallets')->where('organization_id', $organization->id)->sum('balance_tokens'));

        $payment = BillingManualPayment::query()->where('addon_key', 'ai_credits')->firstOrFail();
        $service->applyManual($payment);
        $service->applyManual($payment);

        $this->assertSame(500000, (int) DB::table('billing_ai_wallets')->where('organization_id', $organization->id)->value('balance_tokens'));
    }

    public function test_manual_upgrade_opens_a_prorated_request_and_downgrade_is_refused(): void
    {
        config([
            'billing.plans.starter.prices.year' => 'price_test_starter_year',
            'billing.plans.business.prices.year' => 'price_test_business_year',
        ]);

        $organization = $this->manualOrganization();
        BillingAccount::query()->where('organization_id', $organization->id)->update([
            'plan_key' => 'starter',
            'current_period_start' => now()->subMonths(6),
            'current_period_end' => now()->addMonths(6),
        ]);
        $plans = app(BillingPlanChangeService::class);

        $result = $plans->change($organization, 'business', 'year');

        $this->assertTrue($result['pending']);
        $this->assertGreaterThan(0, $result['amount_minor']);
        $this->assertSame('starter', BillingAccount::query()->where('organization_id', $organization->id)->value('plan_key'));

        BillingAccount::query()->where('organization_id', $organization->id)->update(['plan_key' => 'business']);

        $this->expectException(BillingFlowException::class);
        $plans->change($organization, 'starter', 'year');
    }

    public function test_switching_payment_method_waits_for_the_running_period_and_manual_can_be_cancelled(): void
    {
        $organization = $this->manualOrganization();
        $preference = app(BillingPaymentPreference::class);

        $this->assertSame('manual', $preference->current($organization));
        $this->assertNull($preference->switchesAt($organization));

        $preference->set($organization, 'card');

        $this->assertSame('card', $preference->current($organization->refresh()));
        $this->assertNotNull($preference->switchesAt($organization));
        $this->assertTrue(app(BillingAddonService::class)->usesManualBilling($organization), 'The paid manual period keeps running until it ends.');

        BillingAccount::query()->where('organization_id', $organization->id)->update(['current_period_end' => now()->subDay()]);
        $this->assertFalse(app(BillingAddonService::class)->usesManualBilling($organization->refresh()));

        $preference->set($organization->refresh(), 'manual');
        $this->assertTrue(app(BillingAddonService::class)->usesManualBilling($organization->refresh()));

        $growth = app(BillingGrowthService::class);
        $growth->scheduleCancellation($organization, 'other', null);
        $this->assertTrue((bool) BillingAccount::query()->where('organization_id', $organization->id)->value('cancel_at_period_end'));
        $growth->resumeRenewal($organization);
        $this->assertFalse((bool) BillingAccount::query()->where('organization_id', $organization->id)->value('cancel_at_period_end'));
    }

    public function test_payment_method_cannot_be_flipped_more_than_three_times_a_day(): void
    {
        $organization = $this->manualOrganization();
        $preference = app(BillingPaymentPreference::class);

        foreach (['card', 'manual', 'card'] as $method) {
            $preference->set($organization->refresh(), $method);
        }

        $this->expectException(BillingFlowException::class);
        $preference->set($organization->refresh(), 'manual');
    }

    public function test_choosing_manual_payment_really_stops_the_card_renewal_at_the_provider(): void
    {
        $organization = Organization::create(['name' => 'Card Co']);
        BillingAccount::query()->create([
            'organization_id' => $organization->id,
            'provider_customer_id' => 'cus_switch',
            'provider_subscription_id' => 'sub_switch',
            'plan_key' => 'starter',
            'billing_interval' => 'month',
            'status' => 'active',
            'current_period_end' => now()->addDays(10),
        ]);
        config([
            'billing.stripe.secret' => 'sk_test_switch',
            'billing.stripe.api_base' => 'https://billing-provider.test',
        ]);
        Http::fake([
            'https://billing-provider.test/v1/subscriptions/sub_switch' => Http::response([
                'id' => 'sub_switch',
                'status' => 'active',
                'cancel_at_period_end' => true,
            ]),
        ]);

        app(BillingPaymentPreference::class)->set($organization, 'manual');

        Http::assertSent(fn ($request): bool => $request->url() === 'https://billing-provider.test/v1/subscriptions/sub_switch'
            && $request['cancel_at_period_end'] === 'true');
        $this->assertSame('manual', app(BillingPaymentPreference::class)->current($organization->refresh()));
        $this->assertFalse(app(BillingAddonService::class)->usesManualBilling($organization), 'The card subscription keeps running until its period ends.');
    }
}
