<?php

namespace App\Actions\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\Department;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Services\Billing\SeatUsage;
use App\Services\Staff\StaffMonthlyEntitlementService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpdateStaffMember
{
    /**
     * Update a staff profile, log the change as a terms entry and rebuild the salary entries derived from it.
     *
     * @param  array<string, mixed>  $data  validated profile fields
     */
    public function execute(string $staff, array $data, int $actorId): StaffMember
    {
        // A department-scoped manager may not move an employee out of their managed departments.
        if (! StaffController::allowed('staff.manage')) {
            abort_unless(isset($data['department_id']) && in_array((int) $data['department_id'], StaffController::managedDepartmentIds(), true), 403);
        }

        return DB::transaction(function () use ($staff, $data, $actorId): StaffMember {
            $member =
                StaffMember::lockForUpdate()
                    ->findOrFail(
                        $staff,
                    );

            if (! $member->active && ($data['active'] ?? false)) {
                app(SeatUsage::class)->assertAvailable((int) app(TenantContext::class)->id());
            }

            abort_if(
                $data['currency'] !==
                    $member->currency
                && StaffEntry::where(
                    'staff_member_id',
                    $member->id,
                )->exists(),
                422,
            );

            if (
                (
                    isset(
                        $data['active'],
                    )
                    && ! $data['active']
                )
                || (
                    array_key_exists(
                        'department_id',
                        $data,
                    )
                    && (int) $data['department_id'] !==
                        (int) $member->department_id
                )
            ) {
                Department::where(
                    'manager_id',
                    $member->id,
                )->update([
                    'manager_id' => null,
                ]);
            }

            abort_if(
                $member->user_id
                && array_key_exists(
                    'contact_email',
                    $data,
                )
                && $data['contact_email'] !== $member->contact_email,
                422,
                'This employee already has an account, so the email cannot be changed here.',
            );

            $before =
                $member->toArray();

            $member->update(
                $data,
            );

            StaffEntry::create([
                'staff_member_id' => $member->id,

                'created_by' => $actorId,

                'request_id' => (string) Str::uuid(),

                'kind' => 'terms',

                'occurred_on' => today()->toDateString(),

                'amount' => 0,

                'terms' => [
                    'before' => $before,

                    'after' => $member->toArray(),
                ],
            ]);

            /*
             * Salary entries are derived from the terms history, so
             * rebuild them now instead of leaving the stored balance
             * stale until someone opens this employee's ledger.
             */
            app(
                StaffMonthlyEntitlementService::class,
            )->syncMember(
                $member,
                $actorId,
            );

            return $member;
        });
    }
}
