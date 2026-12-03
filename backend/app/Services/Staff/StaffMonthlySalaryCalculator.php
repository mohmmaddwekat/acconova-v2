<?php

namespace App\Services\Staff;

use App\Support\InventoryQuantity as Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class StaffMonthlySalaryCalculator
{
    /**
     * A full month earns the agreed salary, including weekly rest days.
     * Calendar days prorate employment boundaries and effective salary changes;
     * the working-day divisor applies only to explicit absence deductions.
     *
     * @param  Collection<string, object>  $attendance
     * @param  callable(string): array<string, mixed>  $termsAt
     * @return array<string, int|string|null>
     */
    public function calculate(
        CarbonImmutable $monthStart,
        CarbonImmutable $accrualEnd,
        Collection $attendance,
        callable $termsAt,
        int $absenceDivisor,
        int $globalDeductionUnits,
    ): array {
        $calendarDays = $monthStart->daysInMonth;
        $weightedRateUnits = 0;
        $overridePaidUnits = 0;
        $deductionUnits = 0;
        $presentDays = 0;
        $absentDays = 0;
        $missingDays = 0;
        $payableDays = 0;
        $lastRate = null;

        for ($day = $monthStart; $day->lte($accrualEnd); $day = $day->addDay()) {
            $date = $day->toDateString();
            $terms = $termsAt($date);
            $startedOn = substr((string) ($terms['started_on'] ?? $date), 0, 10);

            if (
                ($terms['basis'] ?? null) !== 'month'
                || ! ($terms['active'] ?? true)
                || $date < $startedOn
            ) {
                continue;
            }

            $rate = (string) ($terms['rate'] ?? '0');
            $rateUnits = Decimal::toUnits($rate);

            if ($rateUnits <= 0) {
                continue;
            }

            $lastRate = $rate;
            $row = $attendance->get($date);
            $status = $row?->status;
            $dayOverrideUnits = $status === 'present'
                ? Decimal::toUnits((string) ($row->day_amount_override ?? '0'))
                : 0;

            // Round the combined base once, so 28/29/30/31 days all total
            // exactly the monthly agreement without per-day rounding drift.
            if ($dayOverrideUnits > 0) {
                $overridePaidUnits += $dayOverrideUnits;
            } else {
                $weightedRateUnits += $rateUnits;
            }

            if ($status === 'absent') {
                $absentDays++;
                $overrideUnits = Decimal::toUnits((string) ($row->deduction_override ?? '0'));
                $deductionUnits += $overrideUnits > 0
                    ? $overrideUnits
                    : ($globalDeductionUnits > 0
                        ? $globalDeductionUnits
                        : intdiv($rateUnits + intdiv($absenceDivisor, 2), $absenceDivisor));

                continue;
            }

            if ($status === 'present') {
                $presentDays++;
                // A late arrival can cost something even though the day is worked.
                $deductionUnits += Decimal::toUnits((string) ($row->deduction_override ?? '0'));
            } else {
                $missingDays++;
            }

            $payableDays++;
        }

        return [
            'amount_units' => max(0, intdiv($weightedRateUnits + intdiv($calendarDays, 2), $calendarDays) + $overridePaidUnits - $deductionUnits),
            'rate' => $lastRate,
            'present_days' => $presentDays,
            'absent_days' => $absentDays,
            'missing_days' => $missingDays,
            'payable_days' => $payableDays,
            'calendar_days' => $calendarDays,
        ];
    }
}
