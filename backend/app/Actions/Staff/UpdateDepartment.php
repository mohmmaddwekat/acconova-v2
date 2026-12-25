<?php

namespace App\Actions\Staff;

use App\Models\Department;
use App\Models\StaffMember;
use Illuminate\Support\Facades\DB;

class UpdateDepartment
{
    /**
     * Rename a department and optionally set its manager, who must belong to the department.
     *
     * @param  array<string, mixed>  $data  name and manager_id
     */
    public function execute(string $department, array $data): Department
    {
        return DB::transaction(function () use ($department, $data): Department {
            $manager = ! empty($data['manager_id']) ? StaffMember::lockForUpdate()->findOrFail($data['manager_id']) : null;
            $item = Department::lockForUpdate()->findOrFail($department);
            if ($manager) {
                abort_unless((int) $manager->department_id === $item->id, 422);
            }
            $item->update($data);

            return $item;
        });
    }
}
