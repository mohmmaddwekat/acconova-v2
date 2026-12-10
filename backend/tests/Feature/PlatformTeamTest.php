<?php

namespace Tests\Feature;

use App\Models\BillingManualPayment;
use App\Models\Organization;
use App\Models\PlatformStaff;
use App\Models\PlatformStaffCommission;
use App\Models\User;
use App\Services\Platform\StaffCommissionService;
use Carbon\Carbon;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformTeamTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function platformAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN])->save();

        return $admin;
    }

    private function confirmedPayment(Organization $organization, int $amountMinor, ?Carbon $paidAt = null): BillingManualPayment
    {
        static $sequence = 0;
        $paidAt ??= now();

        return BillingManualPayment::query()->create([
            'organization_id' => $organization->id,
            'receipt_number' => 'RC-TEAM-'.++$sequence,
            'method' => 'cash',
            'status' => 'confirmed',
            'plan_key' => 'starter',
            'billing_interval' => 'month',
            'period_count' => 1,
            'amount_minor' => $amountMinor,
            'currency' => 'USD',
            'service_period_start' => $paidAt,
            'service_period_end' => $paidAt->copy()->addMonth(),
            'paid_at' => $paidAt,
            'confirmed_at' => $paidAt,
        ]);
    }

    public function test_admin_creates_staff_with_converted_money_and_a_referral_code(): void
    {
        $this->actingAs($this->platformAdmin())
            ->postJson('/admin/team/staff', [
                'name' => 'Lina Marketing',
                'department' => 'marketing',
                'base_salary' => 450.50,
                'currency' => 'usd',
                'status' => 'active',
                'commission_type' => 'percent',
                'commission_rate' => 12.5,
                'commission_months' => 6,
            ])
            ->assertCreated()
            ->assertJsonPath('staff.base_salary_minor', 45050)
            ->assertJsonPath('staff.commission_rate_bp', 1250)
            ->assertJsonPath('staff.currency', 'USD');

        $staff = PlatformStaff::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $staff->referral_code);
    }

    public function test_regular_users_cannot_use_the_team_module(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/admin/team')
            ->assertForbidden();
    }

    public function test_confirmed_payment_of_an_assigned_workspace_earns_a_single_commission(): void
    {
        $staff = PlatformStaff::factory()->create(['commission_rate_bp' => 1000]);
        $organization = Organization::create(['name' => 'Referred Co']);
        $other = Organization::create(['name' => 'Unassigned Co']);

        $this->actingAs($this->platformAdmin())
            ->postJson('/admin/team/assignments', [
                'organization_id' => $organization->id,
                'platform_staff_id' => $staff->id,
            ])
            ->assertOk();

        $payment = $this->confirmedPayment($organization, 19000);
        $payment->touch();
        $payment->save();
        $this->confirmedPayment($other, 19000);

        $commission = PlatformStaffCommission::query()->sole();
        $this->assertSame($staff->id, $commission->platform_staff_id);
        $this->assertSame(1900, $commission->commission_minor);
        $this->assertSame('approved', $commission->status);
    }

    public function test_commission_stops_after_the_staff_members_commission_window(): void
    {
        Carbon::setTestNow('2026-01-01 10:00:00');
        $staff = PlatformStaff::factory()->create(['commission_months' => 2]);
        $organization = Organization::create(['name' => 'Window Co']);
        app(StaffCommissionService::class)->assign($organization, $staff);

        $this->confirmedPayment($organization, 10000, now()->addMonths(1));
        $this->confirmedPayment($organization, 10000, now()->addMonths(3));

        $this->assertSame(1, PlatformStaffCommission::query()->count());
    }

    public function test_referral_code_claims_a_new_workspace_only_when_it_has_no_owner(): void
    {
        $service = app(StaffCommissionService::class);
        $staff = PlatformStaff::factory()->create(['referral_code' => 'REFCODE1']);
        PlatformStaff::factory()->create(['referral_code' => 'REFCODE2', 'status' => 'inactive']);
        $organization = Organization::create(['name' => 'Fresh Co']);

        $this->assertNull($service->claimReferral($organization, 'REFCODE2'));
        $this->assertNull($service->claimReferral($organization, 'unknown'));
        $this->assertSame($staff->id, $service->claimReferral($organization, 'refcode1')?->platform_staff_id);
        $this->assertNull($service->claimReferral($organization, 'REFCODE2'), 'An owned workspace is never re-assigned.');
        $this->assertDatabaseHas('platform_staff_assignments', [
            'organization_id' => $organization->id,
            'platform_staff_id' => $staff->id,
            'source' => 'referral',
        ]);
    }

    public function test_register_page_remembers_a_valid_referral_code_in_a_cookie(): void
    {
        $cookie = $this->get('/register?ref=abcd1234')->getCookie('ac_ref', false);
        $this->assertNotNull($cookie);
        $this->assertSame(
            'ABCD1234',
            CookieValuePrefix::remove(app('encrypter')->decrypt($cookie->getValue(), false)),
        );
    }

    public function test_register_page_ignores_a_malformed_referral_code(): void
    {
        $this->get('/register?ref=<script>')->assertCookieMissing('ac_ref');
    }

    public function test_paying_a_month_freezes_the_sheet_and_cannot_be_repeated(): void
    {
        Carbon::setTestNow('2026-03-15 09:00:00');
        $admin = $this->platformAdmin();
        $staff = PlatformStaff::factory()->create([
            'base_salary_minor' => 100000,
            'commission_rate_bp' => 1000,
            'starts_on' => '2026-01-01',
        ]);
        $organization = Organization::create(['name' => 'Payroll Co']);
        app(StaffCommissionService::class)->assign($organization, $staff);
        $this->confirmedPayment($organization, 20000);
        $voided = $this->confirmedPayment($organization, 50000);
        PlatformStaffCommission::query()->where('source_key', 'manual:'.$voided->id)->firstOrFail()->update(['status' => 'void']);

        $this->actingAs($admin)->postJson('/admin/team/adjustments', [
            'platform_staff_id' => $staff->id,
            'month' => '2026-03',
            'label' => 'Bonus',
            'amount' => 25,
        ])->assertCreated();
        $this->actingAs($admin)->postJson('/admin/team/adjustments', [
            'platform_staff_id' => $staff->id,
            'month' => '2026-03',
            'label' => 'Late penalty',
            'amount' => -5,
        ])->assertCreated();

        $this->actingAs($admin)->postJson("/admin/team/payroll/{$staff->id}/pay", ['month' => '2026-03'])->assertOk();

        $this->assertDatabaseHas('platform_staff_payrolls', [
            'platform_staff_id' => $staff->id,
            'month' => '2026-03',
            'base_minor' => 100000,
            'commissions_minor' => 2000,
            'adjustments_minor' => 2000,
            'total_minor' => 104000,
        ]);
        $this->assertSame(1, PlatformStaffCommission::query()->where('status', 'paid')->count());
        $this->actingAs($admin)->postJson("/admin/team/payroll/{$staff->id}/pay", ['month' => '2026-03'])->assertStatus(422);
        $this->actingAs($admin)->postJson("/admin/team/payroll/{$staff->id}/pay", ['month' => '2026-04'])->assertStatus(422);
    }
}
