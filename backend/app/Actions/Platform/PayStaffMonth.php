<?php

namespace App\Actions\Platform;

use App\Models\PlatformStaff;
use App\Models\PlatformStaffCommission;
use App\Models\PlatformStaffPayroll;
use App\Models\User;
use App\Services\Platform\StaffPayroll;
use Illuminate\Support\Facades\DB;

class PayStaffMonth
{
    public function __construct(private StaffPayroll $payroll) {}

    /**
     * Pay a staff member's month: freeze the sheet into a payroll record and mark the month's commissions paid.
     * A future month, or one already paid, is refused (422).
     */
    public function execute(User $admin, PlatformStaff $staff, string $month): void
    {
        abort_if($month > now()->format('Y-m'), 422, 'A future month cannot be paid.');

        DB::transaction(function () use ($admin, $staff, $month): void {
            $locked = PlatformStaff::query()->whereKey($staff->id)->lockForUpdate()->firstOrFail();

            abort_if($this->payroll->isPaid($locked->id, $month), 422, 'This month is already paid.');

            $row = $this->payroll->row($locked, $month);
            $now = now();

            PlatformStaffPayroll::query()->create([
                'platform_staff_id' => $locked->id,
                'month' => $month,
                'base_minor' => $row['base_minor'],
                'commissions_minor' => $row['commissions_minor'],
                'adjustments_minor' => $row['adjustments_minor'],
                'total_minor' => $row['total_minor'],
                'currency' => $locked->currency,
                'paid_at' => $now,
                'paid_by_user_id' => $admin->id,
            ]);

            $this->payroll->payableCommissions($locked, $month)->update(['status' => PlatformStaffCommission::STATUS_PAID, 'paid_at' => $now]);
        });
    }
}
