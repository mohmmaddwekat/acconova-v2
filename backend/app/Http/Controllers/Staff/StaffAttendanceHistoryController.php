<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Services\Staff\StaffMonthlyEntitlementService;
use App\Support\InventoryQuantity as Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StaffAttendanceHistoryController extends Controller
{
    /**
     * Return one employee's attendance history and complete monthly payroll
     * statement from the employee start date through the current month.
     *
     * Payroll semantics intentionally follow the UI/accounting workflow:
     * gross earnings = work + overtime + bonuses + allowances
     * net entitlement = gross earnings - deductions - advances
     * remaining = net entitlement - payments
     *
     * Advances are therefore NOT treated as payments. They reduce what is owed
     * before normal payments are applied.
     */
    public function __invoke(
        Request $request,
        string $staff,
        StaffMonthlyEntitlementService $entitlements,
    ): JsonResponse {
        $member = StaffMember::findOrFail($staff);

        abort_unless(StaffController::canView($member), 403);
        $canPay = StaffController::canPay($member);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['present', 'absent'])],
            'month' => ['nullable', 'date_format:Y-m'],
            'sort' => ['nullable', Rule::in(['desc', 'asc'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = DB::table('staff_attendances')
            ->where('staff_member_id', $member->id);

        if (! empty($filters['q'])) {
            $search = trim((string) $filters['q']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('occurred_on', 'like', $search.'%')
                    ->orWhere('notes', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['month'])) {
            $month = CarbonImmutable::createFromFormat('!Y-m', (string) $filters['month']);
            abort_unless($month, 422);

            $query->whereBetween('occurred_on', [
                $month->startOfMonth()->toDateString(),
                $month->endOfMonth()->toDateString(),
            ]);
        }

        $summary = (clone $query)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_count")
            ->selectRaw("SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_count")
            ->selectRaw('COALESCE(SUM(quantity), 0) as quantity_total')
            ->selectRaw('COALESCE(SUM(overtime_hours), 0) as overtime_total')
            ->first();

        $sort = (string) ($filters['sort'] ?? 'desc');
        $perPage = (int) ($filters['per_page'] ?? 10);

        $attendance = $query
            ->orderBy('occurred_on', $sort)
            ->orderBy('id', $sort)
            ->paginate(
                $perPage,
                [
                    'id',
                    'occurred_on',
                    'status',
                    'quantity',
                    'overtime_hours',
                    'overtime_rate',
                    'notes',
                    'day_amount_override',
                ],
            );

        $this->annotateDailyEarnings($member, $attendance, $entitlements);

        $currentMonth = CarbonImmutable::today()->startOfMonth();
        $firstMonth = CarbonImmutable::parse((string) $member->started_on)->startOfMonth();

        if ($firstMonth->gt($currentMonth)) {
            $firstMonth = $currentMonth;
        }

        $rangeStart = $firstMonth->startOfMonth()->toDateString();
        $rangeEnd = $currentMonth->endOfMonth()->toDateString();

        $entryMonths = DB::table('staff_entries')
            ->where('staff_member_id', $member->id)
            ->whereNull('deleted_at')
            ->where('kind', '!=', 'terms')
            ->whereBetween('occurred_on', [$rangeStart, $rangeEnd])
            ->selectRaw('substr(occurred_on, 1, 7) as period')
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'work' THEN amount ELSE 0 END), 0) as work")
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'overtime' THEN amount ELSE 0 END), 0) as overtime")
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'bonus' THEN amount ELSE 0 END), 0) as bonus")
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'allowance' THEN amount ELSE 0 END), 0) as allowance")
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'monthly_allowance' THEN amount ELSE 0 END), 0) as monthly_allowance")
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'deduction' THEN amount ELSE 0 END), 0) as deduction")
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE 0 END), 0) as payment")
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = 'advance' THEN amount ELSE 0 END), 0) as advance")
            ->groupByRaw('substr(occurred_on, 1, 7)')
            ->get()
            ->keyBy('period');

        /*
         * Keep the individual payment rows next to the monthly aggregate so the
         * payroll table can correct/delete a specific payment instead of forcing
         * the user to hunt for it in the full employee ledger.
         */
        $paymentEntries = DB::table('staff_entries')
            ->where('staff_member_id', $member->id)
            ->whereNull('deleted_at')
            ->where('kind', 'payment')
            ->whereBetween('occurred_on', [$rangeStart, $rangeEnd])
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get([
                'id',
                'occurred_on',
                'amount',
                'notes',
            ])
            ->groupBy(fn ($payment): string => substr((string) $payment->occurred_on, 0, 7));

        $attendanceMonths = DB::table('staff_attendances')
            ->where('staff_member_id', $member->id)
            ->whereBetween('occurred_on', [$rangeStart, $rangeEnd])
            ->selectRaw('substr(occurred_on, 1, 7) as period')
            ->selectRaw("SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_count")
            ->selectRaw("SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'present' THEN quantity ELSE 0 END), 0) as quantity_total")
            ->selectRaw('COALESCE(SUM(overtime_hours), 0) as overtime_hours')
            ->groupByRaw('substr(occurred_on, 1, 7)')
            ->get()
            ->keyBy('period');

        $payroll = [];

        for (
            $month = $currentMonth;
            $month->gte($firstMonth);
            $month = $month->subMonth()
        ) {
            $period = $month->format('Y-m');
            $entry = $entryMonths->get($period);
            $attendanceMonth = $attendanceMonths->get($period);

            $work = Decimal::toUnits((string) ($entry?->work ?? '0'));
            $overtime = Decimal::toUnits((string) ($entry?->overtime ?? '0'));
            $bonus = Decimal::toUnits((string) ($entry?->bonus ?? '0'));
            $allowances = Decimal::toUnits((string) ($entry?->allowance ?? '0'))
                + Decimal::toUnits((string) ($entry?->monthly_allowance ?? '0'));
            $deductions = abs(Decimal::toUnits((string) ($entry?->deduction ?? '0')));
            $advances = abs(Decimal::toUnits((string) ($entry?->advance ?? '0')));
            $payments = abs(Decimal::toUnits((string) ($entry?->payment ?? '0')));

            $grossEarnings = $work + $overtime + $bonus + $allowances;
            $netEntitlement = $grossEarnings - $deductions - $advances;
            $remaining = $netEntitlement - $payments;

            // Less than half a cent is rounding noise (a prorated day), not an amount still owed or overpaid.
            if (abs($remaining) < 50) {
                $remaining = 0;
            }

            $present = (int) ($attendanceMonth?->present_count ?? 0);
            $absent = (int) ($attendanceMonth?->absent_count ?? 0);
            $hasActivity = $grossEarnings !== 0
                || $deductions !== 0
                || $advances !== 0
                || $payments !== 0
                || $present > 0
                || $absent > 0;

            $status = 'empty';

            if ($hasActivity) {
                if ($netEntitlement < 0 && $payments === 0) {
                    $status = 'advance';
                } elseif ($remaining < 0) {
                    $status = 'overpaid';
                } elseif ($remaining === 0) {
                    $status = 'paid';
                } elseif ($payments > 0) {
                    $status = 'partial';
                } else {
                    $status = 'due';
                }
            }

            $monthPayments = $paymentEntries->get($period, collect())
                ->map(static function ($payment): array {
                    return [
                        'id' => (int) $payment->id,
                        'occurred_on' => substr((string) $payment->occurred_on, 0, 10),
                        'amount' => Decimal::fromUnits(abs(Decimal::toUnits((string) $payment->amount))),
                        'notes' => $payment->notes,
                    ];
                })
                ->values()
                ->all();

            $payroll[] = [
                'period' => $period,
                'basis' => (string) $member->basis,
                'unit' => $member->unit,
                'present' => $present,
                'absent' => $absent,
                'attendance_quantity' => (string) ($attendanceMonth?->quantity_total ?? '0'),
                'attendance_overtime_hours' => (string) ($attendanceMonth?->overtime_hours ?? '0'),
                'work' => Decimal::fromUnits($work),
                'overtime' => Decimal::fromUnits($overtime),
                'bonus' => Decimal::fromUnits($bonus),
                'allowances' => Decimal::fromUnits($allowances),
                'gross_earnings' => Decimal::fromUnits($grossEarnings),
                'deductions' => Decimal::fromUnits($deductions),
                'advances' => Decimal::fromUnits($advances),
                'net_entitlement' => Decimal::fromUnits($netEntitlement),
                'payments' => Decimal::fromUnits($payments),
                'payment_entries' => $monthPayments,
                'remaining' => Decimal::fromUnits($remaining),
                'status' => $status,
            ];
        }

        return response()->json([
            'attendance' => $attendance,
            'summary' => [
                'total' => (int) ($summary?->total ?? 0),
                'present' => (int) ($summary?->present_count ?? 0),
                'absent' => (int) ($summary?->absent_count ?? 0),
                'quantity' => (string) ($summary?->quantity_total ?? '0'),
                'overtime' => (string) ($summary?->overtime_total ?? '0'),
            ],
            'payroll' => [
                'employee' => [
                    'id' => (int) $member->id,
                    'name' => (string) $member->name,
                    'job_title' => $member->job_title,
                    'basis' => (string) $member->basis,
                    'unit' => $member->unit,
                    'rate' => (string) $member->rate,
                    'started_on' => substr((string) $member->started_on, 0, 10),
                    'can_pay' => $canPay,
                ],
                'rows' => $payroll,
                'currency' => $member->currency,
                'history_months' => count($payroll),
            ],
            'adjustments' => DB::table('staff_adjustments')
                ->where('staff_member_id', $member->id)
                ->orderByDesc('starts_on')
                ->get(),
            'can_attendance' => StaffController::canRecordAttendance($member),
            'can_pay' => $canPay,
        ]);
    }

    /**
     * Annotate each paginated attendance row with what it actually earned.
     * Hour/day/piece employees have an exact ledger entry per attendance row
     * ('attendance'); monthly employees are paid once a month, so a present
     * day is shown as its even share of that month's salary ('monthly_share')
     * so the employee can see roughly what one day is worth without implying
     * it was paid separately.
     */
    private function annotateDailyEarnings(
        StaffMember $member,
        LengthAwarePaginator $attendance,
        StaffMonthlyEntitlementService $entitlements,
    ): void {
        $attendanceIds = collect($attendance->items())
            ->map(fn (object $row): int => (int) $row->id)
            ->values();

        if ($attendanceIds->isEmpty()) {
            return;
        }

        $workByAttendance = StaffEntry::query()
            ->where('staff_member_id', $member->id)
            ->where('kind', 'work')
            ->whereIn('terms->attendance_id', $attendanceIds)
            ->get()
            ->keyBy(fn (StaffEntry $entry): int => (int) ($entry->terms['attendance_id'] ?? 0));

        $overtimeByAttendance = StaffEntry::query()
            ->where('staff_member_id', $member->id)
            ->where('kind', 'overtime')
            ->whereIn('terms->attendance_id', $attendanceIds)
            ->get()
            ->keyBy(fn (StaffEntry $entry): int => (int) ($entry->terms['attendance_id'] ?? 0));

        $history = StaffEntry::where('staff_member_id', $member->id)
            ->where('kind', 'terms')
            ->orderBy('occurred_on')
            ->orderBy('id')
            ->get();

        $attendance->through(function (object $row) use (
            $member,
            $workByAttendance,
            $overtimeByAttendance,
            $history,
        ): array {
            $row = (array) $row;
            $date = substr((string) $row['occurred_on'], 0, 10);
            $terms = $this->termsAt($member, $date, $history);
            $basis = (string) ($terms['basis'] ?? $member->basis);

            $workEntry = $workByAttendance->get((int) $row['id']);
            $overtimeEntry = $overtimeByAttendance->get((int) $row['id']);
            $overtimeUnits = $overtimeEntry ? Decimal::toUnits((string) $overtimeEntry->amount) : 0;

            if ($workEntry) {
                $row['earned'] = Decimal::fromUnits(
                    Decimal::toUnits((string) $workEntry->amount) + $overtimeUnits,
                );
                $row['earned_kind'] = 'attendance';

                return $row;
            }

            if ($basis === 'month' && (string) $row['status'] === 'present') {
                $monthStart = CarbonImmutable::parse($date)->startOfMonth();
                $calendarDays = $monthStart->daysInMonth;
                $rateUnits = Decimal::toUnits((string) ($terms['rate'] ?? $member->rate ?? '0'));
                $typedUnits = Decimal::toUnits((string) ($row['day_amount_override'] ?? '0'));
                $shareUnits = $typedUnits > 0
                    ? $typedUnits
                    : ($calendarDays > 0
                        ? intdiv($rateUnits + intdiv($calendarDays, 2), $calendarDays)
                        : 0);

                $row['earned'] = Decimal::fromUnits($shareUnits + $overtimeUnits);
                $row['earned_kind'] = 'monthly_share';

                return $row;
            }

            $row['earned'] = Decimal::fromUnits($overtimeUnits);
            $row['earned_kind'] = $basis === 'month' ? 'monthly_share' : 'attendance';

            return $row;
        });
    }

    /**
     * Resolve the employment terms effective on one date.
     *
     * @return array<string, mixed>
     */
    private function termsAt(StaffMember $member, string $date, Collection $history): array
    {
        $terms = $history->first()?->terms['before'] ?? $member->toArray();

        foreach ($history as $change) {
            if (substr((string) $change->occurred_on, 0, 10) <= $date) {
                $terms = $change->terms['after'] ?? $terms;
            }
        }

        return $terms;
    }
}
