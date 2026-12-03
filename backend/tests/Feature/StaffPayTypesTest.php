<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Services\Staff\StaffScheduledTermsService;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffPayTypesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_monthly_employee_who_starts_mid_month_gets_only_the_days_worked(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '3100', 'started_on' => '2026-05-16']);

        $this->attendance($id, '2026-05-20', 'present');

        // 16 of 31 calendar days: 3100 x 16 / 31.
        $this->assertEquals(1600, $this->monthlyEntry($id, '2026-05'));
    }

    public function test_a_late_arrival_deduction_on_a_present_day_lowers_the_monthly_salary(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '3100', 'started_on' => '2026-01-01']);

        $this->attendance($id, '2026-05-20', 'present', ['deduction_override' => 50]);
        $this->attendance($id, '2026-05-21', 'absent', ['deduction_override' => 100]);

        $this->assertEquals(2950, $this->monthlyEntry($id, '2026-05'));
    }

    public function test_a_temporary_pay_type_change_comes_back_after_its_last_day(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'hour', 'rate' => '8', 'started_on' => '2026-01-01']);

        $this->postJson("/api/staff/{$id}/salary-changes", [
            'basis' => 'day',
            'rate' => '100',
            'effective_on' => '2026-03-01',
            'until_on' => '2026-03-31',
        ])->assertOk();

        $member = DB::table('staff_members')->where('id', $id)->first();
        $this->assertSame('hour', $member->basis);
        $this->assertEquals(8, $member->rate);
        $this->assertSame(2, DB::table('staff_entries')->where('staff_member_id', $id)->where('kind', 'terms')->count());

        $this->attendance($id, '2026-03-10', 'present');
        $this->attendance($id, '2026-04-10', 'present', ['quantity' => 8]);

        $amounts = DB::table('staff_entries')->where('staff_member_id', $id)->where('kind', 'work')->orderBy('occurred_on')->pluck('amount')->all();

        $this->assertEquals([100, 64], array_map('floatval', $amounts));
    }

    public function test_an_archived_employee_can_be_restored_or_deleted_with_everything_recorded_for_them(): void
    {
        $this->signIn();

        $keep = $this->staff(['basis' => 'day', 'rate' => '100', 'started_on' => '2026-01-01']);
        $gone = $this->staff(['basis' => 'day', 'rate' => '100', 'started_on' => '2026-01-01']);

        $this->attendance($gone, '2026-03-10', 'present');
        $this->assertGreaterThan(0, DB::table('staff_entries')->where('staff_member_id', $gone)->count());

        DB::table('staff_members')->whereIn('id', [$keep, $gone])->update(['deleted_at' => now()]);

        $archive = $this->getJson('/api/staff-archive')->assertOk()->json('data');
        $this->assertCount(2, $archive);

        $this->postJson("/api/staff/{$keep}/restore")->assertOk();
        $this->assertNull(DB::table('staff_members')->where('id', $keep)->value('deleted_at'));

        $this->deleteJson("/api/staff/{$gone}/permanent", [])->assertUnprocessable();
        $this->deleteJson("/api/staff/{$gone}/permanent", ['reason' => 'تنظيف'])->assertOk();

        $this->assertSame(0, DB::table('staff_members')->where('id', $gone)->count());
        $this->assertSame(0, DB::table('staff_entries')->where('staff_member_id', $gone)->count());
        $this->assertSame(0, DB::table('staff_attendances')->where('staff_member_id', $gone)->count());
        $this->assertSame(1, DB::table('finance_audit_events')->where('auditable_type', 'StaffMember')->where('auditable_id', $gone)->count());
    }

    public function test_deleting_a_wrongly_recorded_absence_gives_the_deduction_back(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '3100', 'started_on' => '2026-01-01']);

        $this->attendance($id, '2026-05-21', 'absent', ['deduction_override' => 100]);
        $this->assertEquals(3000, $this->monthlyEntry($id, '2026-05'));

        $existing = $this->getJson("/api/quick-entry/existing?type=attendance&date=2026-05-21&staff_id={$id}")
            ->assertOk()
            ->json('data');

        $this->assertSame('attendance', $existing[0]['source']);

        $this->deleteJson("/api/staff/{$id}/attendance/{$existing[0]['id']}", ['reason' => 'سجّلته غائباً بالخطأ'])->assertOk();

        $this->assertEquals(3100, $this->monthlyEntry($id, '2026-05'));
        $this->assertSame(0, DB::table('staff_attendances')->where('staff_member_id', $id)->count());
    }

    public function test_a_temporary_change_ending_in_the_future_reverts_when_its_day_arrives(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '3000', 'started_on' => '2026-01-01']);
        $until = now()->addDays(5)->toDateString();

        $this->postJson("/api/staff/{$id}/salary-changes", [
            'basis' => 'month',
            'rate' => '3500',
            'effective_on' => now()->toDateString(),
            'until_on' => $until,
        ])->assertOk();

        $this->assertEquals(3500, DB::table('staff_members')->where('id', $id)->value('rate'));

        app(TenantContext::class)->set(Organization::query()->firstOrFail(), OrganizationRole::Owner);
        app(StaffScheduledTermsService::class)->apply();
        $this->assertEquals(3500, DB::table('staff_members')->where('id', $id)->value('rate'));

        $this->travelTo(now()->addDays(6));
        app(StaffScheduledTermsService::class)->apply();

        $this->assertEquals(3000, DB::table('staff_members')->where('id', $id)->value('rate'));
    }

    public function test_a_wrong_salary_change_can_be_corrected_and_then_cancelled(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '1800', 'started_on' => '2026-01-01']);

        $this->postJson("/api/staff/{$id}/salary-changes", ['rate' => '2400', 'effective_on' => '2026-03-01'])->assertOk();

        $changeId = $this->getJson("/api/staff/{$id}/salary-changes")->assertOk()->json('history.0.id');
        $this->assertTrue($this->getJson("/api/staff/{$id}/salary-changes")->json('history.0.editable'));

        // Typed 2400 instead of 2000.
        $this->patchJson("/api/staff/{$id}/salary-changes/{$changeId}", ['rate' => '2000'])->assertOk();
        $this->assertEquals(2000, DB::table('staff_members')->where('id', $id)->value('rate'));
        $this->assertEquals(2000, $this->getJson("/api/staff/{$id}/salary-changes")->json('history.0.new_rate'));

        // Not a raise at all: cancel it.
        $this->deleteJson("/api/staff/{$id}/salary-changes/{$changeId}")->assertOk();
        $this->assertEquals(1800, DB::table('staff_members')->where('id', $id)->value('rate'));
        $this->assertCount(0, $this->getJson("/api/staff/{$id}/salary-changes")->json('history'));
    }

    public function test_correcting_a_raise_changes_the_salary_owed_for_the_months_after_it(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '1800', 'started_on' => '2026-01-01']);

        $this->postJson("/api/staff/{$id}/salary-changes", ['rate' => '2400', 'effective_on' => '2026-03-01'])->assertOk();
        $this->attendance($id, '2026-03-10', 'present');

        $this->assertEquals(2400, $this->monthlyEntry($id, '2026-03'));

        $changeId = $this->getJson("/api/staff/{$id}/salary-changes")->json('history.0.id');
        $this->patchJson("/api/staff/{$id}/salary-changes/{$changeId}", ['rate' => '2000'])->assertOk();

        $this->assertEquals(2000, $this->monthlyEntry($id, '2026-03'));
    }

    public function test_a_monthly_salary_that_rose_in_steps_pays_each_month_at_its_own_rate(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '2000', 'started_on' => '2026-01-01']);

        $this->postJson("/api/staff/{$id}/salary-changes", ['rate' => '2200', 'effective_on' => '2026-03-01'])->assertOk();
        $this->postJson("/api/staff/{$id}/salary-changes", ['rate' => '3000', 'effective_on' => '2026-05-01'])->assertOk();

        foreach (['2026-01-15', '2026-03-15', '2026-05-15'] as $day) {
            $this->attendance($id, $day, 'present');
        }

        $this->assertEquals(2000, $this->monthlyEntry($id, '2026-01'));
        $this->assertEquals(2000, $this->monthlyEntry($id, '2026-02'));
        $this->assertEquals(2200, $this->monthlyEntry($id, '2026-03'));
        $this->assertEquals(2200, $this->monthlyEntry($id, '2026-04'));
        $this->assertEquals(3000, $this->monthlyEntry($id, '2026-05'));
    }

    public function test_a_daily_employee_gets_a_different_amount_on_a_chosen_day(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'day', 'rate' => '40', 'started_on' => '2026-01-01']);

        $this->attendance($id, '2026-03-10', 'present');
        $this->attendance($id, '2026-03-11', 'present', ['day_amount_override' => 55]);
        $this->attendance($id, '2026-03-12', 'present', ['day_amount_override' => 30]);

        $amounts = DB::table('staff_entries')->where('staff_member_id', $id)->where('kind', 'work')->orderBy('occurred_on')->pluck('amount')->map(fn ($value) => (float) $value)->all();

        $this->assertEquals([40.0, 55.0, 30.0], $amounts);
    }

    public function test_correcting_an_earlier_change_carries_into_the_next_one(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '1000', 'started_on' => '2026-01-01']);

        $this->postJson("/api/staff/{$id}/salary-changes", ['rate' => '1500', 'effective_on' => '2026-02-01'])->assertOk();
        $this->postJson("/api/staff/{$id}/salary-changes", ['rate' => '2000', 'effective_on' => '2026-03-01'])->assertOk();

        $history = $this->getJson("/api/staff/{$id}/salary-changes")->json('history');
        $first = collect($history)->firstWhere('effective_on', '2026-02-01');

        // The first raise was wrong: cancel it, the second then goes from 1000 straight to 2000.
        $this->deleteJson("/api/staff/{$id}/salary-changes/{$first['id']}")->assertOk();

        $left = $this->getJson("/api/staff/{$id}/salary-changes")->json('history');
        $this->assertCount(1, $left);
        $this->assertEquals(1000, $left[0]['old_rate']);
        $this->assertEquals(2000, DB::table('staff_members')->where('id', $id)->value('rate'));
    }

    public function test_a_monthly_employee_can_earn_overtime_hours_and_extra_pieces_for_one_day_only(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '3000', 'started_on' => '2026-01-01']);

        $this->attendance($id, '2026-05-20', 'present', [
            'overtime_hours' => 3,
            'overtime_rate' => 20,
            'extra_pieces' => 40,
            'extra_piece_rate' => 40,
        ]);

        $amount = fn (string $kind): float => (float) DB::table('staff_entries')->where('staff_member_id', $id)->where('kind', $kind)->whereNull('deleted_at')->sum('amount');

        $this->assertEquals(60, $amount('overtime'));
        $this->assertEquals(1600, $amount('bonus'));

        // Marking the same day again without the extras removes them: they belong to that day only.
        $this->attendance($id, '2026-05-20', 'present');

        $this->assertEquals(0, $amount('overtime'));
        $this->assertEquals(0, $amount('bonus'));
    }

    public function test_the_attendance_page_saves_extra_pieces_for_the_ticked_row(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '3000', 'started_on' => '2026-01-01']);

        $this->postJson('/api/staff-attendance/bulk', [
            'scope' => 'selected',
            'occurred_on' => '2026-05-20',
            'status' => 'present',
            'overtime_hours' => '0',
            'overtime_rate' => '0',
            'staff_ids' => [$id],
            'overrides' => [['staff_id' => $id, 'status' => 'present', 'extra_pieces' => '40', 'extra_piece_rate' => '40']],
        ])->assertOk();

        $bonus = fn (): float => (float) DB::table('staff_entries')->where('staff_member_id', $id)->where('kind', 'bonus')->whereNull('deleted_at')->sum('amount');

        $this->assertEquals(1600, $bonus());

        $this->postJson('/api/staff-attendance/bulk', [
            'scope' => 'selected',
            'occurred_on' => '2026-05-20',
            'status' => 'present',
            'overtime_hours' => '0',
            'overtime_rate' => '0',
            'staff_ids' => [$id],
            'overrides' => [['staff_id' => $id, 'status' => 'present', 'extra_pieces' => '0', 'extra_piece_rate' => '0']],
        ])->assertOk();

        $this->assertEquals(0, $bonus());
    }

    public function test_a_deduction_typed_for_several_days_hits_only_the_absent_days(): void
    {
        $this->signIn();

        $id = $this->staff(['basis' => 'month', 'rate' => '3100', 'started_on' => '2026-01-01']);

        $this->postJson('/api/staff-attendance/bulk', [
            'scope' => 'selected',
            'occurred_on' => '2026-05-21',
            'dates' => ['2026-05-20', '2026-05-21'],
            'absent_dates' => ['2026-05-21'],
            'status' => 'present',
            'overtime_hours' => '0',
            'overtime_rate' => '0',
            'staff_ids' => [$id],
            'overrides' => [['staff_id' => $id, 'deduction_override' => '100']],
        ])->assertOk();

        $this->assertEquals(3000, $this->monthlyEntry($id, '2026-05'));
    }

    private function monthlyEntry(int $id, string $period): string
    {
        return (string) DB::table('staff_entries')
            ->where('staff_member_id', $id)
            ->where('kind', 'work')
            ->whereDate('occurred_on', $period.'-01')
            ->value('amount');
    }

    /** @param array<string, mixed> $extra */
    private function attendance(int $id, string $date, string $status, array $extra = []): void
    {
        $result = $this->postJson('/api/quick-entry', ['rows' => [[
            'type' => 'attendance',
            'date' => $date,
            'staff_id' => $id,
            'attendance_status' => $status,
            ...$extra,
        ]]])->assertOk()->json('data.0');

        $this->assertTrue($result['ok'], json_encode($result));
    }

    /** @param array<string, mixed> $attributes */
    private function staff(array $attributes): int
    {
        return (int) $this->postJson('/api/staff', [
            'name' => 'Pay Test',
            'job_title' => 'Worker',
            'monthly_allowance' => '0',
            'currency' => 'ILS',
            ...$attributes,
        ])->assertCreated()->json('data.id');
    }

    private function signIn(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Pay types workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $this->actingAs($user)->withSession([
            OrganizationAccess::SESSION_KEY => $organization->id,
        ]);
    }
}
