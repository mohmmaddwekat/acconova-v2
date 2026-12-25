<?php

namespace Tests\Feature;

use App\Models\PlatformStaff;
use App\Models\PlatformStaffPayroll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformTeamPayrollTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['platform_role' => User::PLATFORM_ROLE_ADMIN, 'platform_permissions' => null])->save();

        return $user;
    }

    private function staffPayload(array $overrides = []): array
    {
        return [
            'name' => 'Sara Support', 'department' => PlatformStaff::DEPARTMENTS[0], 'base_salary' => 1200, 'currency' => 'usd',
            'status' => 'active', 'commission_type' => PlatformStaff::COMMISSION_TYPES[0], ...$overrides,
        ];
    }

    public function test_staff_is_created_with_a_referral_code_and_minor_unit_salary(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/team/staff', $this->staffPayload())
            ->assertCreated()
            ->assertJsonPath('staff.base_salary_minor', 120000)
            ->assertJsonPath('staff.currency', 'USD');

        $this->assertNotEmpty(PlatformStaff::query()->sole()->referral_code);
    }

    public function test_invalid_staff_is_rejected(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/team/staff', $this->staffPayload(['base_salary' => -5]))
            ->assertUnprocessable()->assertJsonValidationErrors('base_salary');
    }

    public function test_a_month_can_be_paid_once_and_future_months_are_refused(): void
    {
        $admin = $this->admin();
        $staff = PlatformStaff::query()->create(['name' => 'Sara Support', 'department' => PlatformStaff::DEPARTMENTS[0], 'currency' => 'USD', 'status' => 'active', 'commission_type' => PlatformStaff::COMMISSION_TYPES[0], 'base_salary_minor' => 100000, 'referral_code' => PlatformStaff::newReferralCode()]);
        $month = now()->format('Y-m');

        $this->actingAs($admin)->postJson("/admin/team/payroll/{$staff->id}/pay", ['month' => $month])->assertOk();

        $paid = PlatformStaffPayroll::query()->sole();
        $this->assertSame(100000, $paid->total_minor);

        $this->actingAs($admin)->postJson("/admin/team/payroll/{$staff->id}/pay", ['month' => $month])->assertUnprocessable();
        $this->actingAs($admin)->postJson("/admin/team/payroll/{$staff->id}/pay", ['month' => now()->addMonths(2)->format('Y-m')])->assertUnprocessable();
        $this->assertSame(1, PlatformStaffPayroll::query()->count());
    }
}
