<?php

namespace App\Actions\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffMember;
use App\Services\Billing\SeatUsage;
use App\Tenancy\TenantContext;

class CreateStaffMember
{
    /**
     * Create an employee: company managers anywhere, team managers only inside their own departments.
     *
     * @param  array<string, mixed>  $data  validated profile fields
     */
    public function execute(array $data): StaffMember
    {
        $canManageTeam = StaffController::allowed('staff.team_manage')
            && isset($data['department_id'])
            && in_array((int) $data['department_id'], StaffController::managedDepartmentIds(), true);

        abort_unless(StaffController::allowed('staff.manage') || $canManageTeam, 403);

        if ($data['active'] ?? true) {
            app(SeatUsage::class)->assertAvailable((int) app(TenantContext::class)->id());
        }

        return StaffMember::create($data);
    }
}
