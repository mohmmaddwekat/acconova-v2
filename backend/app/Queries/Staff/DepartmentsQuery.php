<?php

namespace App\Queries\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\Department;
use App\Models\StaffMember;

class DepartmentsQuery
{
    /**
     * Departments and staff in the viewer's scope: everything for full viewers, managed departments for team viewers.
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $everyone = StaffController::allowed('staff.view');

        return [
            'departments' => Department::when(! $everyone, fn ($query) => $query->whereIn('id', StaffController::managedDepartmentIds()))->orderBy('name')->get(),
            'staff' => StaffMember::when(! $everyone, fn ($query) => $query->whereIn('department_id', StaffController::managedDepartmentIds()))->orderBy('name')->get(['id', 'name', 'department_id', 'active']),
            'can_manage' => StaffController::allowed('staff.manage'),
        ];
    }
}
