<?php

namespace App\Services\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffAdjustmentCorrections
{
    /**
     * Correct or delete a recurring payroll adjustment.
     */
    public function adjustment(
        Request $request,
        string $staff,
        string $adjustment,
    ): JsonResponse {
        $data = $request->validated();

        DB::transaction(
            function () use (
                $request,
                $staff,
                $adjustment,
                $data,
            ): void {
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

                $row =
                    DB::table(
                        'staff_adjustments',
                    )
                        ->where(
                            'staff_member_id',
                            $member->id,
                        )
                        ->where(
                            'id',
                            $adjustment,
                        )
                        ->first();

                abort_unless(
                    $row,
                    404,
                );

                $before =
                    (array) $row;

                if (
                    $request->isMethod(
                        'DELETE',
                    )
                ) {
                    DB::table(
                        'staff_adjustments',
                    )
                        ->where(
                            'id',
                            $row->id,
                        )
                        ->delete();

                    StaffCorrections::audit(
                        $member,
                        'adjustment',
                        (int) $row->id,
                        'delete',
                        $data['reason'],
                        $before,
                    );

                    return;
                }

                $last =
                    StaffEntry::withTrashed()
                        ->where(
                            'staff_member_id',
                            $member->id,
                        )
                        ->where(
                            'terms->adjustment_id',
                            (int) $row->id,
                        )
                        ->max(
                            'occurred_on',
                        );

                abort_if(
                    $last
                        && (
                            (
                                isset(
                                    $data['amount'],
                                )
                                && (string) $data['amount'] !==
                                (string) $row->amount
                            )
                            || (
                                isset(
                                    $data['starts_on'],
                                )
                                && $data['starts_on'] !==
                                $row->starts_on
                            )
                        ),
                    422,
                );

                $start =
                    $data['starts_on']
                    ?? $row->starts_on;

                $end =
                    $data['ends_on']
                    ?? null;

                abort_if(
                    $start <
                        substr(
                            (string) $member->started_on,
                            0,
                            10,
                        )
                        || (
                            $end
                            && (
                                $end <
                                $start
                                || (
                                    $last
                                    && $end <
                                    substr(
                                        (string) $last,
                                        0,
                                        10,
                                    )
                                )
                            )
                        ),
                    422,
                );

                $reason =
                    $data['reason'];

                unset(
                    $data['reason'],
                );

                DB::table(
                    'staff_adjustments',
                )
                    ->where(
                        'id',
                        $row->id,
                    )
                    ->update([
                        ...$data,

                        'updated_at' => now(),
                    ]);

                StaffCorrections::audit(
                    $member,
                    'adjustment',
                    (int) $row->id,
                    'update',
                    $reason,
                    $before,
                    [
                        ...$before,
                        ...$data,
                    ],
                );
            },
        );

        return response()->json([
            'saved' => true,
        ]);
    }
}
