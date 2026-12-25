<?php

namespace App\Services\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\StaffController;
use App\Models\Department;
use App\Models\StaffMember;
use App\Models\Task;
use App\Models\TaskProject;
use App\Support\TaskAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Task page shell, metadata and dashboard data.
 */
class TaskDashboardScreen
{
    /**
     * Render the current Task Management page using the consolidated React
     * surface. The view is inferred from the matched URL so route definitions
     * can share this single controller action.
     */
    public function page(
        Request $request,
    ): InertiaResponse {
        $taskId = $request->route(
            'task',
        );

        $teamId = $request->route(
            'team',
        );

        /*
         * Task routes declare their intended React surface through a route
         * default. Keeping that decision in the route table makes nested
         * resources such as teams predictable and avoids fragile URL suffix
         * matching.
         */
        $view = (string) (
            $request->route(
                'view',
            )
            ?? 'dashboard'
        );

        if (
            str_starts_with(
                $view,
                'teams',
            )
        ) {
            abort_unless(
                TaskAccess::allowed(
                    'teams.view',
                    $request->user(),
                ),
                403,
            );
        }

        return Inertia::render(
            'TaskManagement',
            [
                'taskView' => $view,
                'taskId' => $taskId !== null
                    ? (int) $taskId
                    : null,
                'teamId' => $teamId !== null
                    ? (int) $teamId
                    : null,
                'taskPermissions' => app(TaskWorkspacePayloads::class)->browserPermissions(
                    $request,
                ),
            ],
        );
    }

    /**
     * Return options and permissions required by all Task Management pages.
     */
    public function meta(
        Request $request,
    ): JsonResponse {
        $staffQuery =
            StaffMember::query()
                ->where(
                    'active',
                    true,
                );

        if (
            ! TaskAccess::allowed(
                'tasks.assign_all',
            )
        ) {
            if (
                TaskAccess::allowed(
                    'tasks.assign_team',
                )
            ) {
                $staffQuery->whereIn(
                    'department_id',
                    StaffController::managedDepartmentIds(),
                );
            } else {
                $staff =
                    TaskAccess::currentStaff(
                        $request->user(),
                    );

                $staffQuery->where(
                    'id',
                    $staff?->id
                        ?? 0,
                );
            }
        }

        return response()->json([
            'capabilities' => [
                'can_create' => TaskAccess::allowed(
                    'tasks.create',
                ),

                'can_view_team' => TaskAccess::canViewTeam(),

                'can_view_all' => TaskAccess::allowed(
                    'tasks.view_all',
                ),

                'can_assign_team' => TaskAccess::allowed(
                    'tasks.assign_team',
                ),

                'can_assign_all' => TaskAccess::allowed(
                    'tasks.assign_all',
                ),

                'can_archive' => TaskAccess::allowed(
                    'tasks.archive',
                ),

                'can_reports' => TaskAccess::allowed(
                    'tasks.reports',
                ),

                'can_manage_projects' => TaskAccess::allowed(
                    'tasks.projects_manage',
                ),
            ],

            'staff' => $staffQuery
                ->orderBy(
                    'name',
                )
                ->get([
                    'id',
                    'name',
                    'job_title',
                    'department_id',
                    'user_id',
                ]),

            'departments' => Department::query()
                ->orderBy(
                    'name',
                )
                ->get([
                    'id',
                    'name',
                    'manager_id',
                ]),

            'projects' => TaskProject::query()
                ->where(
                    'status',
                    '!=',
                    'archived',
                )
                ->orderBy(
                    'name',
                )
                ->get([
                    'id',
                    'name',
                    'status',
                    'starts_on',
                    'due_on',
                ]),
        ]);
    }

    /**
     * Return real dashboard metrics from tasks visible to the current account.
     */
    public function dashboard(
        Request $request,
    ): JsonResponse {
        $visible =
            TaskAccess::applyVisible(
                Task::query()
                    ->operational(),
                $request->user(),
            );

        $total =
            (clone $visible)
                ->count();

        $completed =
            (clone $visible)
                ->where(
                    'status',
                    'completed',
                )
                ->count();

        $inProgress =
            (clone $visible)
                ->where(
                    'status',
                    'in_progress',
                )
                ->count();

        $overdue =
            (clone $visible)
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

        $averageProgress =
            (int) round(
                (float) (
                    (clone $visible)
                        ->avg(
                            'progress',
                        )
                    ?? 0
                ),
            );

        $statuses =
            (clone $visible)
                ->selectRaw(
                    'status, COUNT(*) as total',
                )
                ->groupBy(
                    'status',
                )
                ->pluck(
                    'total',
                    'status',
                );

        $priorities =
            (clone $visible)
                ->selectRaw(
                    'priority, COUNT(*) as total',
                )
                ->groupBy(
                    'priority',
                )
                ->pluck(
                    'total',
                    'priority',
                );

        $currentTasks =
            (clone $visible)
                ->with([
                    'project:id,name',
                    'department:id,name',
                    'primaryAssignee:id,name',
                ])
                ->whereNotIn(
                    'status',
                    [
                        'completed',
                        'cancelled',
                    ],
                )
                ->orderByRaw(
                    'CASE priority
                        WHEN "urgent" THEN 1
                        WHEN "high" THEN 2
                        WHEN "normal" THEN 3
                        ELSE 4
                    END',
                )
                ->orderBy(
                    'due_on',
                )
                ->limit(
                    8,
                )
                ->get()
                ->map(
                    fn (
                        Task $task,
                    ): array => app(TaskWorkspacePayloads::class)->serializeTask(
                        $task,
                    ),
                )
                ->values();

        $daily =
            collect(
                range(
                    27,
                    0,
                ),
            )
                ->map(
                    function (
                        int $daysAgo,
                    ) use (
                        $visible,
                    ): array {
                        $date =
                            today()
                                ->subDays(
                                    $daysAgo,
                                );

                        return [
                            'date' => $date
                                ->toDateString(),

                            'count' => (clone $visible)
                                ->whereDate(
                                    'updated_at',
                                    $date,
                                )
                                ->count(),
                        ];
                    },
                );

        return response()->json([
            'metrics' => [
                'total' => $total,

                'in_progress' => $inProgress,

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

                'average_progress' => $averageProgress,
            ],

            'statuses' => $statuses,

            'priorities' => $priorities,

            'daily_activity' => $daily,

            'current_tasks' => $currentTasks,

            'team_preview' => TaskAccess::canViewTeam()
                ? app(TaskTeamDirectory::class)->teamRows(
                    $request,
                    6,
                )
                : [],
        ]);
    }
}
