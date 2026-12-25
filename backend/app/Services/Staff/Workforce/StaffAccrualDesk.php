<?php

namespace App\Services\Staff\Workforce;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Support\InventoryQuantity as Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Salary accrual from recorded attendance.
 */
class StaffAccrualDesk
{
    /**
     * Accrue eligible recurring payroll rules through one month.
     */
    public function accrue(
        Request $request,
        string $staff,
    ): JsonResponse {
        $data =
            $request->validate([
                'through' => [
                    'required',
                    'date_format:Y-m',
                ],
            ]);

        $through =
            CarbonImmutable::createFromFormat(
                '!Y-m',
                $data['through'],
            );

        abort_unless(
            $through->lt(
                today()->startOfMonth(),
            ),
            422,
        );

        $count =
            DB::transaction(
                function () use (
                    $staff,
                    $through,
                ): int {
                    $member =
                        StaffMember::lockForUpdate()
                            ->findOrFail(
                                $staff,
                            );

                    abort_unless(
                        StaffController::canPay(
                            $member,
                        ),
                        403,
                    );

                    abort_unless(
                        $member->active,
                        409,
                    );

                    $count =
                        0;

                    $history =
                        StaffEntry::where(
                            'staff_member_id',
                            $member->id,
                        )
                            ->where(
                                'kind',
                                'terms',
                            )
                            ->orderBy(
                                'occurred_on',
                            )
                            ->orderBy(
                                'id',
                            )
                            ->get();

                    foreach (
                        DB::table(
                            'staff_adjustments',
                        )
                            ->where(
                                'staff_member_id',
                                $member->id,
                            )
                            ->get() as $rule
                    ) {
                        $start =
                            CarbonImmutable::parse(
                                $rule->starts_on,
                            )->startOfMonth();

                        abort_if(
                            $start->diffInMonths(
                                $through,
                                false,
                            ) >
                                600,
                            422,
                        );

                        for (
                            $month =
                                $start;
                            $month->lte(
                                $through,
                            );
                            $month =
                                $month->addMonth()
                        ) {
                            $date =
                                max(
                                    $month->toDateString(),
                                    $rule->starts_on,
                                );

                            if (
                                $rule->ends_on
                                && $date >
                                $rule->ends_on
                            ) {
                                continue;
                            }

                            if (
                                ! (
                                    app(StaffAttendanceDesk::class)->termsAt(
                                        $member,
                                        $date,
                                        $history,
                                    )['active']
                                    ?? true
                                )
                            ) {
                                continue;
                            }

                            if (
                                StaffEntry::where(
                                    'staff_member_id',
                                    $member->id,
                                )
                                    ->where(
                                        'terms->adjustment_id',
                                        $rule->id,
                                    )
                                    ->where(
                                        'terms->period',
                                        $month->format(
                                            'Y-m',
                                        ),
                                    )
                                    ->exists()
                            ) {
                                continue;
                            }

                            $amount =
                                Decimal::toUnits(
                                    $rule->amount,
                                )
                                * (
                                    $rule->kind ===
                                    'deduction'
                                    ? -1
                                    : 1
                                );

                            app(StaffAttendanceDesk::class)->entry(
                                $member,
                                $rule->kind,
                                $date,
                                $amount,
                                $rule->label,
                                [
                                    'adjustment_id' => $rule->id,

                                    'period' => $month->format(
                                        'Y-m',
                                    ),
                                ],
                            );

                            $count++;
                        }
                    }

                    return $count;
                },
            );

        return response()->json([
            'created' => $count,
        ]);
    }
}
