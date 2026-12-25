<?php

namespace App\Queries\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffMember;
use Illuminate\Support\Facades\DB;

class StaffWorkforceQuery
{
    /**
     * Attendance (20 per page) and recurring payroll adjustments of one employee, with what the viewer may do.
     *
     * @return array<string, mixed>
     */
    public function forMember(StaffMember $member): array
    {
        return [
            'attendance' => DB::table('staff_attendances')->where('staff_member_id', $member->id)->orderByDesc('occurred_on')->paginate(20),
            'adjustments' => DB::table('staff_adjustments')->where('staff_member_id', $member->id)->orderByDesc('starts_on')->get(),
            'can_attendance' => StaffController::canRecordAttendance($member),
            'can_pay' => StaffController::canPay($member),
        ];
    }
}
