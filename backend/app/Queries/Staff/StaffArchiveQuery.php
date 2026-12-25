<?php

namespace App\Queries\Staff;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StaffArchiveQuery
{
    /**
     * Archived employees the viewer may manage, newest first, with how many records each holds.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function members(): Collection
    {
        return StaffMember::onlyTrashed()->orderByDesc('deleted_at')->get()
            ->filter(fn (StaffMember $member): bool => StaffController::canManage($member))
            ->map(fn (StaffMember $member): array => [
                'id' => (int) $member->id,
                'name' => $member->name,
                'job_title' => $member->job_title,
                'basis' => $member->basis,
                'archived_at' => $member->deleted_at?->toISOString(),
                'records' => $this->counts($member),
            ])->values();
    }

    /**
     * @return array<string, int>
     */
    public function counts(StaffMember $member): array
    {
        return [
            'entries' => (int) DB::table('staff_entries')->where('staff_member_id', $member->id)->count(),
            'attendance' => (int) DB::table('staff_attendances')->where('staff_member_id', $member->id)->count(),
            'adjustments' => (int) DB::table('staff_adjustments')->where('staff_member_id', $member->id)->count(),
        ];
    }
}
