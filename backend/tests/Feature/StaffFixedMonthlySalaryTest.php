<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffFixedMonthlySalaryTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        $this->organization = Organization::create(['name' => 'Fixed monthly salary']);
        $this->organization->users()->attach($owner->id, ['role' => 'owner']);
        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
    }

    /** @return array<string, array{string, int}> */
    public static function fullMonths(): array
    {
        $cases = [];

        foreach (['2026-02-28', '2024-02-29', '2026-04-30', '2026-01-31'] as $date) {
            foreach ([0, 26, 30] as $workDays) {
                $cases[$date.' working days '.$workDays] = [$date, $workDays];
            }
        }

        return $cases;
    }

    #[DataProvider('fullMonths')]
    public function test_a_full_month_is_exactly_the_agreed_salary_with_or_without_attendance(string $end, int $workDays): void
    {
        $this->travelTo(CarbonImmutable::parse($end));
        $this->preferences(['staff_working_days_per_month' => $workDays]);
        $start = CarbonImmutable::parse($end)->startOfMonth()->toDateString();
        $staff = $this->employee($start);
        $this->balance($staff, '3000.0000');

        // Check the batch writer directly before a ledger read can repair it.
        $this->bulk($staff, $start, 'present');
        $this->assertDatabaseHas('staff_entries', [
            'staff_member_id' => $staff,
            'kind' => 'work',
            'occurred_on' => $start,
            'amount' => '3000.0000',
        ]);
        $this->balance($staff, '3000.0000');

        $this->postJson('/api/staff/'.$staff.'/entries', [
            'request_id' => (string) Str::uuid(),
            'kind' => 'payment',
            'occurred_on' => $end,
            'amount' => '700',
        ])->assertCreated();
        $this->balance($staff, '2300.0000');
        $this->balance($staff, '2300.0000');
        $this->assertSame(1, DB::table('staff_entries')->where('staff_member_id', $staff)->where('kind', 'work')->whereNull('deleted_at')->count());
    }

    public function test_correcting_hire_date_restores_july_salary_for_bulk_attendance_and_preserves_the_payment_and_raise(): void
    {
        $this->travelTo(CarbonImmutable::parse('2021-09-01'));
        $staff = $this->employee('2021-08-01', 'month', '3500');
        $profile = ['name' => 'Worker', 'basis' => 'month', 'rate' => '5000', 'monthly_allowance' => '0', 'active' => true];
        $this->patchJson('/api/staff/'.$staff, [...$profile, 'started_on' => '2021-08-01'])->assertOk();

        $this->travelTo(CarbonImmutable::parse('2021-09-30'));
        $this->patchJson('/api/staff/'.$staff, [...$profile, 'started_on' => '2021-07-01'])->assertOk();
        $this->assertDatabaseHas('staff_entries', [
            'staff_member_id' => $staff, 'kind' => 'work', 'occurred_on' => '2021-07-01',
            'amount' => '3500.0000', 'deleted_at' => null,
        ]);
        $this->postJson('/api/staff/'.$staff.'/entries', [
            'request_id' => (string) Str::uuid(), 'kind' => 'payment', 'occurred_on' => '2021-07-31', 'amount' => '3500',
        ])->assertCreated();

        $dates = [];
        for ($day = CarbonImmutable::parse('2021-07-01'); $day->month === 7; $day = $day->addDay()) {
            if (! $day->isFriday()) {
                $dates[] = $day->toDateString();
            }
        }
        $this->postJson('/api/staff-attendance/bulk', [
            'scope' => 'selected', 'staff_ids' => [$staff], 'dates' => $dates, 'occurred_on' => $dates[0],
            'status' => 'present', 'quantity' => '1', 'overtime_hours' => '0', 'overtime_rate' => '0',
        ])->assertOk()->assertJsonPath('processed', 26);

        $july = DB::table('staff_entries')->where('staff_member_id', $staff)->where('kind', 'work')
            ->whereDate('occurred_on', '2021-07-01')->whereNull('deleted_at')->sole();
        $this->assertSame(26, json_decode($july->terms, true)['present_days']);
        $this->assertEquals(3500, $july->amount);

        // A legacy profile can already have the corrected date but no live salary row.
        DB::table('staff_entries')->where('id', $july->id)->update(['deleted_at' => now()]);
        $this->getJson('/api/staff/'.$staff.'/workforce?month=2021-07')->assertOk()
            ->assertJsonPath('summary.present', 26)->assertJsonPath('summary.absent', 0)
            ->assertJsonPath('payroll.rows.2.period', '2021-07')->assertJsonPath('payroll.rows.2.present', 26)
            ->assertJsonPath('payroll.rows.2.work', '3500.0000')->assertJsonPath('payroll.rows.2.payments', '3500.0000')
            ->assertJsonPath('payroll.rows.2.remaining', '0.0000')->assertJsonPath('payroll.rows.2.status', 'paid')
            ->assertJsonPath('payroll.rows.1.work', '3500.0000')->assertJsonPath('payroll.rows.0.work', '5000.0000');
        $this->balance($staff, '8500.0000');
        $this->balance($staff, '8500.0000');
        $live = DB::table('staff_entries')->where('staff_member_id', $staff)->whereNull('deleted_at');
        $this->assertSame(3, (clone $live)->where('kind', 'work')->count());
        $this->assertSame(1, (clone $live)->where('kind', 'payment')->count());
    }

    public function test_a_later_corrected_start_removes_only_unearned_salary_and_retains_the_payment_in_the_statement(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-30'));
        $staff = $this->employee('2026-08-01');
        $this->balance($staff, '6000.0000');
        $this->postJson('/api/staff/'.$staff.'/entries', [
            'request_id' => (string) Str::uuid(), 'kind' => 'payment', 'occurred_on' => '2026-08-31', 'amount' => '2000',
        ])->assertCreated();
        $this->patchJson('/api/staff/'.$staff, [
            'name' => 'Worker', 'basis' => 'month', 'rate' => '3000', 'monthly_allowance' => '0',
            'started_on' => '2026-09-16', 'active' => true,
        ])->assertOk();

        $this->postJson('/api/staff/'.$staff.'/accrue', ['through' => '2026-08'])->assertOk()->assertJsonPath('created', 0);
        $this->getJson('/api/staff/'.$staff.'/workforce')->assertOk()
            ->assertJsonPath('payroll.rows.0.work', '1500.0000')
            ->assertJsonPath('payroll.rows.1.period', '2026-08')
            ->assertJsonPath('payroll.rows.1.work', '0.0000')
            ->assertJsonPath('payroll.rows.1.payments', '2000.0000');
        $this->balance($staff, '-500.0000');
    }

    public function test_first_month_includes_only_employed_calendar_days_even_when_starting_on_friday(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-30'));
        $this->preferences(['staff_working_days_per_month' => 30]);
        $staff = $this->employee('2026-09-16');
        $this->balance($staff, '1500.0000');
        $this->bulk($staff, '2026-09-16', 'present');
        $this->assertDatabaseHas('staff_entries', ['staff_member_id' => $staff, 'kind' => 'work', 'amount' => '1500.0000']);

        // September 18 is Friday: it is an employed calendar day.
        $friday = $this->employee('2026-09-18');
        $this->balance($friday, '1300.0000');
        $future = $this->employee('2026-10-01');
        $this->balance($future, '0.0000');
        $this->assertDatabaseMissing('staff_entries', ['staff_member_id' => $staff, 'kind' => 'work', 'occurred_on' => '2026-08-01']);
    }

    public function test_absences_use_explicit_or_default_deductions_without_removing_weekly_rest_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-30'));
        $this->preferences(['staff_working_days_per_month' => 30]);
        $staff = $this->employee('2026-09-01');
        $this->bulk($staff, '2026-09-04', 'absent');
        $this->assertDatabaseHas('staff_entries', ['staff_member_id' => $staff, 'kind' => 'work', 'amount' => '2900.0000']);
        $this->balance($staff, '2900.0000');
        $this->bulk($staff, '2026-09-05', 'absent', ['deduction_override' => '40']);
        $this->balance($staff, '2860.0000');
        $this->bulk($staff, '2026-09-04', 'present');
        $this->balance($staff, '2960.0000');

        $this->postJson('/api/staff/'.$staff.'/entries', [
            'request_id' => (string) Str::uuid(), 'kind' => 'deduction',
            'occurred_on' => '2026-09-30', 'amount' => '60',
        ])->assertCreated();
        $this->balance($staff, '2900.0000');
    }

    public function test_global_absence_setting_never_grants_a_full_month_to_a_new_employee(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-17'));
        $this->preferences(['staff_working_days_per_month' => 30, 'absent_deduction_per_day' => '50']);
        $staff = $this->employee('2026-09-16');
        $this->balance($staff, '200.0000');
        $this->bulk($staff, '2026-09-16', 'absent');
        $this->assertDatabaseHas('staff_entries', ['staff_member_id' => $staff, 'kind' => 'work', 'amount' => '150.0000']);
        $this->balance($staff, '150.0000');
        $this->bulk($staff, '2026-09-17', 'absent', ['deduction_override' => '20']);
        $this->balance($staff, '130.0000');
    }

    public function test_a_raise_is_prorated_from_its_effective_date_and_continues_next_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-01'));
        $this->preferences(['staff_working_days_per_month' => 30]);
        $staff = $this->employee('2026-09-01');
        $this->travelTo(CarbonImmutable::parse('2026-09-16'));
        $this->patchJson('/api/staff/'.$staff, [
            'name' => 'Worker', 'basis' => 'month', 'rate' => '3300',
            'monthly_allowance' => '0', 'started_on' => '2026-09-01', 'active' => true,
        ])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-09-30'));
        $this->balance($staff, '3150.0000');
        $this->bulk($staff, '2026-09-02', 'present');
        $this->assertDatabaseHas('staff_entries', ['staff_member_id' => $staff, 'kind' => 'work', 'amount' => '3150.0000']);
        $this->travelTo(CarbonImmutable::parse('2026-10-31'));
        $this->balance($staff, '6450.0000');
        $this->bulk($staff, '2026-09-02', 'present');
        $this->assertDatabaseHas('staff_entries', ['staff_member_id' => $staff, 'kind' => 'work', 'occurred_on' => '2026-09-01', 'amount' => '3150.0000']);
    }

    public function test_daily_salary_requires_presence_and_allows_a_different_amount_for_one_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-30'));
        $staff = $this->employee('2026-09-01', 'day', '50');
        $this->balance($staff, '0.0000');
        $this->bulk($staff, '2026-09-01', 'present');
        $this->bulk($staff, '2026-09-02', 'present', ['day_amount_override' => '40']);
        $this->bulk($staff, '2026-09-03', 'absent');
        $this->balance($staff, '90.0000');
    }

    /** @param  array<string, mixed>  $preferences */
    private function preferences(array $preferences): void
    {
        $this->organization->preferences = $preferences;
        $this->organization->save();
        $this->assertEquals($preferences, $this->organization->fresh()->preferences);
        app(TenantContext::class)->set($this->organization, OrganizationRole::Owner);
    }

    private function employee(string $start, string $basis = 'month', string $rate = '3000'): int
    {
        return $this->postJson('/api/staff', [
            'name' => 'Worker', 'basis' => $basis, 'rate' => $rate,
            'monthly_allowance' => '0', 'started_on' => $start,
        ])->assertCreated()->json('data.id');
    }

    /** @param  array<string, string>  $override */
    private function bulk(int $staff, string $date, string $status, array $override = []): void
    {
        $this->postJson('/api/staff-attendance/bulk', [
            'scope' => 'selected', 'occurred_on' => $date, 'status' => $status,
            'quantity' => '1', 'overtime_hours' => '0', 'overtime_rate' => '0',
            'staff_ids' => [$staff], 'overrides' => [['staff_id' => $staff, ...$override]],
        ])->assertOk()->assertJsonPath('processed', 1);
    }

    private function balance(int $staff, string $expected): void
    {
        $this->getJson('/api/staff/'.$staff.'/ledger')->assertOk()->assertJsonPath('balance', $expected);
    }
}
