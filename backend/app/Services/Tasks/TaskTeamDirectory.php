<?php

namespace App\Services\Tasks;

use App\Http\Controllers\Staff\StaffController;
use App\Models\Department;
use App\Models\StaffMember;
use App\Models\Task;
use App\Models\TaskTeam;
use App\Support\TaskAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Team hierarchy lookups, authorization and serialization shared by task screens.
 */
class TaskTeamDirectory
{
    /**
     * Return the team ids visible to the current account.
     *
     * null means unrestricted company-wide access.
     *
     * @return list<int>|null
     */
    public function teamScopeIds(
        Request $request,
    ): ?array {
        $tenant =
            app(
                TenantContext::class,
            );

        $role =
            $tenant
                ->role()
                ->value;

        if (
            in_array(
                $role,
                [
                    'owner',
                    'admin',
                ],
                true,
            )
            || TaskAccess::allowed(
                'tasks.view_all',
                $request->user(),
            )
        ) {
            return null;
        }

        $ids =
            collect();

        $managedDepartments =
            StaffController::managedDepartmentIds();

        if ($managedDepartments !== []) {
            $ids = $ids->merge(
                TaskTeam::query()
                    ->whereIn(
                        'department_id',
                        $managedDepartments,
                    )
                    ->pluck(
                        'id',
                    ),
            );
        }

        $staff =
            TaskAccess::currentStaff(
                $request->user(),
            );

        if ($staff) {
            $memberTeams =
                TaskTeam::query()
                    ->whereHas(
                        'members',
                        fn (
                            Builder $query,
                        ) => $query->where(
                            'staff_members.id',
                            $staff->id,
                        ),
                    )
                    ->pluck(
                        'id',
                    )
                    ->map(
                        fn ($id): int => (int) $id,
                    );

            $ledTeams =
                TaskTeam::query()
                    ->where(
                        'leader_staff_member_id',
                        $staff->id,
                    )
                    ->pluck(
                        'id',
                    )
                    ->map(
                        fn ($id): int => (int) $id,
                    );

            $ids =
                $ids
                    ->merge(
                        $memberTeams,
                    )
                    ->merge(
                        $ledTeams,
                    );

            foreach (
                $ledTeams as $ledTeamId
            ) {
                $ids = $ids->merge(
                    $this->teamDescendantIds(
                        $ledTeamId,
                    ),
                );
            }
        }

        return $ids
            ->map(
                fn ($id): int => (int) $id,
            )
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Return every descendant id below one team.
     *
     * @return list<int>
     */
    public function teamDescendantIds(
        int $teamId,
    ): array {
        $descendants = [];
        $frontier = [
            $teamId,
        ];

        while ($frontier !== []) {
            $children =
                TaskTeam::query()
                    ->whereIn(
                        'parent_task_team_id',
                        $frontier,
                    )
                    ->pluck(
                        'id',
                    )
                    ->map(
                        fn ($id): int => (int) $id,
                    )
                    ->all();

            $children =
                array_values(
                    array_diff(
                        $children,
                        $descendants,
                    ),
                );

            if ($children === []) {
                break;
            }

            $descendants =
                array_values(
                    array_unique([
                        ...$descendants,
                        ...$children,
                    ]),
                );

            $frontier =
                $children;
        }

        return $descendants;
    }

    /**
     * Ensure the current account may create or move a top-level team in a
     * department. Team leaders may create descendants below teams they lead,
     * but cannot create arbitrary top-level teams.
     */
    public function authorizeTeamDepartment(
        int $departmentId,
        Request $request,
    ): void {
        $role =
            app(
                TenantContext::class,
            )
                ->role()
                ->value;

        if (
            in_array(
                $role,
                [
                    'owner',
                    'admin',
                ],
                true,
            )
            || TaskAccess::allowed(
                'tasks.view_all',
                $request->user(),
            )
        ) {
            return;
        }

        abort_unless(
            in_array(
                $departmentId,
                StaffController::managedDepartmentIds(),
                true,
            ),
            403,
        );
    }

    /**
     * Authorize one granular action and ensure the team is inside the caller's
     * hierarchy scope. teams.subteams.manage works as an umbrella for editing
     * descendant team content, while move/archive remain explicit permissions.
     */
    public function authorizeTeamAction(
        TaskTeam $team,
        string $permission,
        Request $request,
    ): void {
        $allowed =
            TaskAccess::allowed(
                $permission,
                $request->user(),
            );

        if (
            ! $allowed
            && $team->parent_task_team_id !== null
            && in_array(
                $permission,
                [
                    'teams.update',
                    'teams.members.manage',
                    'teams.lead.manage',
                    'teams.projects.manage',
                ],
                true,
            )
        ) {
            $allowed =
                TaskAccess::allowed(
                    'teams.subteams.manage',
                    $request->user(),
                );
        }

        abort_unless(
            $allowed,
            403,
        );

        $scopeIds =
            $this->teamScopeIds(
                $request,
            );

        abort_unless(
            $scopeIds === null
            || in_array(
                (int) $team->id,
                $scopeIds,
                true,
            ),
            403,
        );
    }

    /**
     * Reload one team with the relations needed by the browser.
     */
    public function freshTeam(
        TaskTeam $team,
    ): TaskTeam {
        $relations = [
            'department:id,name',
            'leader:id,name,job_title',
            'members:id,name,job_title,department_id,user_id',
            'projects:id,name,description,accent',
        ];

        $team->refresh();

        $relations[] =
            'parent:id,name';

        return $team
            ->load(
                $relations,
            )
            ->loadCount(
                'children',
            );
    }

    /**
     * Serialize one persisted team for the Task Management browser surface.
     *
     * @return array<string, mixed>
     */
    public function serializeTeam(
        TaskTeam $team,
    ): array {
        return [
            'id' => (int) $team->id,

            'name' => $team->name,

            'description' => $team->description,

            'department_id' => (int) $team->department_id,

            'department' => $team->department?->name,

            'parent_team_id' => $team->parent_task_team_id !== null
                ? (int) $team->parent_task_team_id
                : null,

            'parent_team_name' => $team->parent?->name,

            'child_count' => (int) (
                $team->children_count
                ?? 0
            ),

            'leader_id' => $team->leader_staff_member_id !== null
                ? (int) $team->leader_staff_member_id
                : null,

            'leader_name' => $team->leader?->name,

            'capacity' => (int) $team->capacity,

            'priority' => $team->priority,

            'member_ids' => $team
                ->members
                ->pluck(
                    'id',
                )
                ->map(
                    fn ($id): int => (int) $id,
                )
                ->values(),

            'project_ids' => $team
                ->projects
                ->pluck(
                    'id',
                )
                ->map(
                    fn ($id): int => (int) $id,
                )
                ->values(),
        ];
    }

    /**
     * Build real employee workload rows.
     *
     * @return list<array<string, mixed>>
     */
    public function teamRows(
        Request $request,
        ?int $limit = null,
    ): array {
        $staff =
            StaffMember::query()
                ->where(
                    'active',
                    true,
                );

        if (
            ! TaskAccess::allowed(
                'tasks.view_all',
            )
        ) {
            $staff->whereIn(
                'department_id',
                StaffController::managedDepartmentIds(),
            );
        }

        if ($limit) {
            $staff->limit(
                $limit,
            );
        }

        return $staff
            ->orderBy(
                'name',
            )
            ->get()
            ->map(
                function (
                    StaffMember $member,
                ): array {
                    $tasks =
                        Task::query()
                            ->operational()
                            ->where(
                                'primary_assignee_id',
                                $member->id,
                            );

                    $total =
                        (clone $tasks)
                            ->count();

                    $completed =
                        (clone $tasks)
                            ->where(
                                'status',
                                'completed',
                            )
                            ->count();

                    $overdue =
                        (clone $tasks)
                            ->whereNotIn(
                                'status',
                                [
                                    'completed',
                                    'cancelled',
                                ],
                            )
                            ->whereDate(
                                'due_on',
                                '<',
                                today(),
                            )
                            ->count();

                    $active =
                        (clone $tasks)
                            ->whereNotIn(
                                'status',
                                [
                                    'completed',
                                    'cancelled',
                                ],
                            )
                            ->count();

                    return [
                        'id' => $member->id,

                        'name' => $member->name,

                        'job_title' => $member->job_title,

                        'department_id' => $member->department_id,

                        'active_tasks' => $active,

                        'completed_tasks' => $completed,

                        'overdue_tasks' => $overdue,

                        'completion_rate' => $total > 0
                            ? (int) round(
                                (
                                    $completed
                                    / $total
                                )
                                    * 100,
                            )
                            : 0,

                        'load' => match (true) {
                            $active >= 15
                                || $overdue >= 5 => 'critical',

                            $active >= 10
                                || $overdue >= 3 => 'busy',

                            $active <= 3 => 'light',

                            default => 'balanced',
                        },
                    ];
                },
            )
            ->values()
            ->all();
    }

    /**
     * Build department-level workload summaries.
     *
     * @return list<array<string, mixed>>
     */
    public function departmentRows(
        Request $request,
    ): array {
        $query =
            Department::query();

        if (
            ! TaskAccess::allowed(
                'tasks.view_all',
            )
        ) {
            $query->whereIn(
                'id',
                StaffController::managedDepartmentIds(),
            );
        }

        return $query
            ->orderBy(
                'name',
            )
            ->get()
            ->map(
                function (
                    Department $department,
                ): array {
                    $members =
                        StaffMember::where(
                            'department_id',
                            $department->id,
                        )
                            ->where(
                                'active',
                                true,
                            )
                            ->count();

                    $tasks =
                        Task::query()
                            ->operational()
                            ->where(
                                'department_id',
                                $department->id,
                            );

                    $total =
                        (clone $tasks)
                            ->count();

                    $completed =
                        (clone $tasks)
                            ->where(
                                'status',
                                'completed',
                            )
                            ->count();

                    $overdue =
                        (clone $tasks)
                            ->whereNotIn(
                                'status',
                                [
                                    'completed',
                                    'cancelled',
                                ],
                            )
                            ->whereDate(
                                'due_on',
                                '<',
                                today(),
                            )
                            ->count();

                    return [
                        'id' => $department->id,

                        'name' => $department->name,

                        'members' => $members,

                        'tasks_total' => $total,

                        'completed' => $completed,

                        'overdue' => $overdue,

                        'completion_rate' => $total > 0
                            ? (int) round(
                                (
                                    $completed
                                    / $total
                                )
                                    * 100,
                            )
                            : 0,
                    ];
                },
            )
            ->values()
            ->all();
    }

    /**
     * Determine currently active employees from database-backed sessions.
     *
     * @return list<array<string, mixed>>
     */
    public function activeMembers(
        Request $request,
    ): array {
        if (
            config(
                'session.driver',
            )
            !== 'database'
        ) {
            return [];
        }

        $activeUserIds =
            DB::connection(
                config(
                    'session.connection',
                ),
            )
                ->table(
                    config(
                        'session.table',
                        'sessions',
                    ),
                )
                ->whereNotNull(
                    'user_id',
                )
                ->where(
                    'last_activity',
                    '>=',
                    now()
                        ->subMinutes(
                            15,
                        )
                        ->timestamp,
                )
                ->pluck(
                    'last_activity',
                    'user_id',
                );

        if (
            $activeUserIds->isEmpty()
        ) {
            return [];
        }

        $staff =
            StaffMember::query()
                ->where(
                    'active',
                    true,
                )
                ->whereIn(
                    'user_id',
                    $activeUserIds
                        ->keys(),
                );

        if (
            ! TaskAccess::allowed(
                'tasks.view_all',
            )
        ) {
            $staff->whereIn(
                'department_id',
                StaffController::managedDepartmentIds(),
            );
        }

        return $staff
            ->orderBy(
                'name',
            )
            ->get()
            ->map(
                fn (
                    StaffMember $member,
                ): array => [
                    'id' => $member->id,

                    'name' => $member->name,

                    'job_title' => $member->job_title,

                    'department_id' => $member->department_id,

                    'last_activity' => (int) (
                        $activeUserIds[$member->user_id]
                        ?? 0
                    ),
                ],
            )
            ->values()
            ->all();
    }
}
