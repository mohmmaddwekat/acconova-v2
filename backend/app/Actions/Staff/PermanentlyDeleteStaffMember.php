<?php

namespace App\Actions\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\Department;
use App\Models\FinanceAuditEvent;
use App\Models\StaffMember;
use App\Queries\Staff\StaffArchiveQuery;
use Illuminate\Support\Facades\DB;

class PermanentlyDeleteStaffMember
{
    /** Tables that hold records of one employee and block deleting the employee row. */
    private const OWNED_TABLES = ['staff_entries', 'staff_attendances', 'staff_adjustments', 'staff_corrections'];

    public function __construct(private StaffArchiveQuery $archive) {}

    /**
     * Deletes an archived employee and every record that belongs to them: salary and payment entries, attendance,
     * adjustments and the correction log. The deletion itself is kept in the audit log with what it removed.
     */
    public function execute(string $staff, string $reason, ?int $actorId): void
    {
        DB::transaction(function () use ($staff, $reason, $actorId): void {
            $member = StaffMember::withTrashed()->lockForUpdate()->findOrFail($staff);

            abort_unless(StaffController::canManage($member), 403);

            $removed = $this->archive->counts($member);

            Department::where('manager_id', $member->id)->update(['manager_id' => null]);

            foreach (self::OWNED_TABLES as $table) {
                DB::table($table)->where('staff_member_id', $member->id)->delete();
            }

            DB::table('staff_invitations')->where('staff_member_id', $member->id)->delete();

            $snapshot = $member->toArray();

            $member->forceDelete();

            FinanceAuditEvent::create([
                'auditable_type' => 'StaffMember',
                'auditable_id' => $member->id,
                'action' => 'permanently_deleted',
                'reason' => $reason,
                'before_payload' => $snapshot,
                'after_payload' => ['removed' => $removed],
                'created_by' => $actorId,
                'created_at' => now(),
            ]);
        });
    }
}
