<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\FinanceAuditEvent;
use App\Models\StaffMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The staff archive: employees that were archived (hidden from the lists), which can be brought back or deleted
 * for good together with everything recorded for them.
 */
class StaffArchiveController extends Controller
{
    /** Tables that hold records of one employee and block deleting the employee row. */
    private const OWNED_TABLES = ['staff_entries', 'staff_attendances', 'staff_adjustments', 'staff_corrections'];

    public function index(): JsonResponse
    {
        abort_unless(StaffController::allowed('staff.manage') || StaffController::allowed('staff.team_manage'), 403);

        $members = StaffMember::onlyTrashed()
            ->orderByDesc('deleted_at')
            ->get()
            ->filter(fn (StaffMember $member): bool => StaffController::canManage($member))
            ->map(fn (StaffMember $member): array => [
                'id' => (int) $member->id,
                'name' => $member->name,
                'job_title' => $member->job_title,
                'basis' => $member->basis,
                'archived_at' => $member->deleted_at?->toISOString(),
                'records' => $this->counts($member),
            ])
            ->values();

        return response()->json(['data' => $members]);
    }

    public function restore(string $staff): JsonResponse
    {
        $member = StaffMember::onlyTrashed()->findOrFail($staff);

        abort_unless(StaffController::canManage($member), 403);

        $member->restore();

        return response()->json(['saved' => true]);
    }

    /**
     * Deletes an archived employee and every record that belongs to them: salary and payment entries, attendance,
     * adjustments and the correction log. The deletion itself is kept in the audit log with what it removed.
     */
    public function destroyPermanently(Request $request, string $staff): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($staff, $data): void {
            $member = StaffMember::withTrashed()->lockForUpdate()->findOrFail($staff);

            abort_unless(StaffController::canManage($member), 403);

            $removed = $this->counts($member);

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
                'reason' => $data['reason'],
                'before_payload' => $snapshot,
                'after_payload' => ['removed' => $removed],
                'created_by' => auth()->id(),
                'created_at' => now(),
            ]);
        });

        return response()->json(['saved' => true]);
    }

    /** @return array<string, int> */
    private function counts(StaffMember $member): array
    {
        return [
            'entries' => (int) DB::table('staff_entries')->where('staff_member_id', $member->id)->count(),
            'attendance' => (int) DB::table('staff_attendances')->where('staff_member_id', $member->id)->count(),
            'adjustments' => (int) DB::table('staff_adjustments')->where('staff_member_id', $member->id)->count(),
        ];
    }
}
