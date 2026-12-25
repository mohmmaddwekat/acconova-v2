<?php

namespace App\Services\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Http\Controllers\Staff\StaffWorkforceController;
use App\Models\Department;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Services\Finance\AccountingPeriodService;
use App\Support\InventoryQuantity as Decimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffCorrections
{
    /**
     * Store one immutable audit entry describing a Staff correction.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function audit(
        StaffMember $member,
        string $entity,
        int $id,
        string $action,
        string $reason,
        array $before,
        ?array $after = null,
    ): void {
        DB::table(
            'staff_corrections',
        )->insert([
            'organization_id' => $member->organization_id,

            'staff_member_id' => $member->id,

            'created_by' => auth()->id(),

            'entity' => $entity,

            'entity_id' => $id,

            'action' => $action,

            'reason' => $reason,

            'before' => json_encode(
                $before,
                JSON_THROW_ON_ERROR,
            ),

            'after' => $after
                ? json_encode(
                    $after,
                    JSON_THROW_ON_ERROR,
                )
                : null,

            'created_at' => now(),

            'updated_at' => now(),
        ]);
    }

    /**
     * Correct or delete a payroll ledger entry.
     */
    public function entry(
        Request $request,
        string $staff,
        string $entry,
    ): JsonResponse {
        $data = $request->validated();

        DB::transaction(
            function () use (
                $request,
                $staff,
                $entry,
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
                    StaffEntry::where(
                        'staff_member_id',
                        $member->id,
                    )->findOrFail(
                        $entry,
                    );

                abort_if(
                    $row->kind ===
                        'terms'
                        || isset($row->terms['attendance_id'])
                        || isset($row->terms['adjustment_id'])
                        || ($row->terms['accrual'] ?? false),
                    422,
                );

                $before =
                    $row->toArray();

                $periods = app(AccountingPeriodService::class);
                $periods->assertOpen($row->occurred_on);
                if (isset($data['occurred_on'])) {
                    if ($row->kind === 'work' || $data['occurred_on'] < substr((string) $member->started_on, 0, 10)) {
                        throw ValidationException::withMessages(['occurred_on' => ['Use the source payroll record or a date on or after employment started.']]);
                    }
                    $periods->assertOpen($data['occurred_on']);
                    $row->occurred_on = $data['occurred_on'];
                }

                if (
                    $request->isMethod(
                        'DELETE',
                    )
                ) {
                    $row->delete();

                    self::audit(
                        $member,
                        'entry',
                        $row->id,
                        'delete',
                        $data['reason'],
                        $before,
                    );

                    return;
                }

                if (
                    $row->kind ===
                    'work'
                ) {
                    $quantity =
                        (string) (
                            $data['quantity']
                            ?? $row->quantity
                        );

                    abort_if(
                        (
                            $row->terms['basis']
                            ?? null
                        ) ===
                            'month'
                            && Decimal::toUnits(
                                $quantity,
                            ) !==
                            10000,
                        422,
                    );

                    $row->quantity =
                        $quantity;

                    $row->amount =
                        Decimal::fromUnits(
                            intdiv(
                                Decimal::toUnits(
                                    $quantity,
                                )
                                    * Decimal::toUnits(
                                        $row->rate,
                                    )
                                    + 5000,
                                10000,
                            ),
                        );
                } else {
                    abort_unless(
                        isset(
                            $data['amount'],
                        ),
                        422,
                    );

                    $row->amount =
                        Decimal::fromUnits(
                            Decimal::toUnits(
                                $data['amount'],
                            )
                                * (
                                    in_array(
                                        $row->kind,
                                        [
                                            'deduction',
                                            'payment',
                                            'advance',
                                        ],
                                        true,
                                    )
                                    ? -1
                                    : 1
                                ),
                        );
                }

                if (array_key_exists('notes', $data)) {
                    $row->notes = $data['notes'];
                }

                $row->save();

                self::audit(
                    $member,
                    'entry',
                    $row->id,
                    'update',
                    $data['reason'],
                    $before,
                    $row->toArray(),
                );
            },
        );

        return response()->json([
            'saved' => true,
        ]);
    }

    /**
     * Delete or replace attendance inside the dedicated attendance scope.
     */
    public function attendance(
        Request $request,
        string $staff,
        string $attendance,
        StaffWorkforceController $workforce,
    ): JsonResponse {
        $data = $request->validated();

        return DB::transaction(
            function () use (
                $staff,
                $attendance,
                $request,
                $data,
                $workforce,
            ): JsonResponse {
                $member =
                    StaffMember::lockForUpdate()
                        ->findOrFail(
                            $staff,
                        );

                abort_unless(
                    StaffController::canRecordAttendance(
                        $member,
                    ),
                    403,
                );

                $row =
                    DB::table(
                        'staff_attendances',
                    )
                        ->where(
                            'staff_member_id',
                            $member->id,
                        )
                        ->where(
                            'id',
                            $attendance,
                        )
                        ->first();

                abort_unless(
                    $row,
                    404,
                );

                self::audit(
                    $member,
                    'attendance',
                    (int) $row->id,
                    $request->isMethod(
                        'DELETE',
                    )
                        ? 'delete'
                        : 'replace',
                    $data['reason'],
                    (array) $row,
                );

                StaffEntry::where(
                    'staff_member_id',
                    $member->id,
                )
                    ->where(
                        'terms->attendance_id',
                        (int) $row->id,
                    )
                    ->delete();

                StaffEntry::where('staff_member_id', $member->id)
                    ->where('terms->extra_for_attendance', (int) $row->id)
                    ->delete();

                DB::table(
                    'staff_attendances',
                )
                    ->where(
                        'id',
                        $row->id,
                    )
                    ->delete();

                $response = $request->isMethod('DELETE')
                    ? response()->json(['saved' => true])
                    : $workforce->attendance($request, $staff);

                // Rebuild both old and new monthly periods, and attendance-backed entries.
                app(StaffMonthlyEntitlementService::class)->syncMember($member, (int) $request->user()->id);

                return $response;
            },
        );
    }

    /**
     * Archive an employee only inside the caller's allowed Staff scope.
     */
    public function destroy(
        Request $request,
        string $staff,
    ): JsonResponse {
        $data = $request->validated();

        DB::transaction(
            function () use (
                $staff,
                $data,
            ): void {
                $member =
                    StaffMember::lockForUpdate()
                        ->findOrFail(
                            $staff,
                        );

                abort_unless(
                    StaffController::canManage(
                        $member,
                    ),
                    403,
                );

                abort_if(
                    Decimal::toUnits(
                        (string) StaffEntry::where(
                            'staff_member_id',
                            $member->id,
                        )->sum(
                            'amount',
                        ),
                    ) !==
                        0,
                    422,
                );

                self::audit(
                    $member,
                    'staff',
                    $member->id,
                    'delete',
                    $data['reason'],
                    $member->toArray(),
                );

                Department::where(
                    'manager_id',
                    $member->id,
                )->update([
                    'manager_id' => null,
                ]);

                DB::table(
                    'staff_invitations',
                )
                    ->where(
                        'staff_member_id',
                        $member->id,
                    )
                    ->whereNull(
                        'accepted_at',
                    )
                    ->delete();

                $member->update([
                    'active' => false,
                ]);

                $member->delete();
            },
        );

        return response()->json([
            'saved' => true,
        ]);
    }
}
