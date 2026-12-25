<?php

namespace App\Queries\Reports;

use App\Models\User;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class ScheduledReportsQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Whether the user may create, update or run scheduled reports.
     */
    public static function canManage(?User $user): bool
    {
        return $user !== null
            && (WorkspaceFeaturePermissions::allows($user, 'reports.scheduled.create')
                || WorkspaceFeaturePermissions::allows($user, 'reports.scheduled.update')
                || WorkspaceFeaturePermissions::allows($user, 'reports.scheduled.run'));
    }

    /**
     * Schedules, the latest 100 runs and the members who can receive them.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user): array
    {
        $organizationId = $this->tenant->id();

        $schedules = DB::table('scheduled_reports')->where('organization_id', $organizationId)->latest('id')->get()
            ->map(fn ($row): array => [
                ...((array) $row),
                'recipient_user_ids' => $row->recipient_user_ids ? json_decode($row->recipient_user_ids, true) : [],
            ]);

        $runs = DB::table('scheduled_report_runs as run')
            ->leftJoin('scheduled_reports as schedule', 'schedule.id', '=', 'run.scheduled_report_id')
            ->where('run.organization_id', $organizationId)
            ->latest('run.generated_at')->limit(100)
            ->get(['run.id', 'run.scheduled_report_id', 'run.report_type', 'run.snapshot', 'run.generated_at', 'schedule.name as schedule_name'])
            ->map(fn ($row): array => [
                ...((array) $row),
                'snapshot' => $row->snapshot ? json_decode($row->snapshot, true) : [],
            ]);

        $members = DB::table('memberships as membership')
            ->join('users as user', 'user.id', '=', 'membership.user_id')
            ->where('membership.organization_id', $organizationId)
            ->orderBy('user.name')->get(['user.id', 'user.name']);

        return ['schedules' => $schedules, 'runs' => $runs, 'members' => $members, 'can_manage' => self::canManage($user)];
    }

    public function find(string|int $id): ?object
    {
        return DB::table('scheduled_reports')->where('organization_id', $this->tenant->id())->where('id', (int) $id)->first();
    }

    /**
     * Whether every user id belongs to a member of the organization.
     *
     * @param  list<int|string>  $userIds
     */
    public function allMembers(array $userIds): bool
    {
        $valid = DB::table('memberships')->where('organization_id', $this->tenant->id())->whereIn('user_id', $userIds)
            ->pluck('user_id')->map(fn ($id): int => (int) $id)->sort()->values()->all();

        $requested = collect($userIds)->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();

        return $valid === $requested;
    }
}
