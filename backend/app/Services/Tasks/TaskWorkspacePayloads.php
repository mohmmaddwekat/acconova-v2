<?php

namespace App\Services\Tasks;

use App\Models\StaffMember;
use App\Models\Task;
use App\Models\TaskProject;
use App\Models\TaskTeam;
use App\Support\TaskAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Builds the task workspace and task detail payloads the browser screens render.
 */
class TaskWorkspacePayloads
{
    /**
     * Return the consolidated Task Management payload consumed by the current
     * React workspace.
     */
    public function workspaceData(
        Request $request,
    ): JsonResponse {
        $tasks =
            TaskAccess::applyVisible(
                Task::query()
                    ->operational()
                    ->with([
                        'project:id,name,accent',
                        'department:id,name',
                        'primaryAssignee:id,name,user_id',
                        'assignees:id,name,user_id,department_id',
                    ])
                    ->withCount([
                        'assignees',
                    ]),
                $request->user(),
            )
                ->where(
                    'status',
                    '!=',
                    'cancelled',
                )
                ->latest(
                    'id',
                )
                ->get();

        $visibleTaskIds =
            $tasks
                ->pluck(
                    'id',
                );

        $members =
            StaffMember::query()
                ->leftJoin(
                    'departments',
                    'departments.id',
                    '=',
                    'staff_members.department_id',
                )
                ->leftJoin(
                    'users',
                    'users.id',
                    '=',
                    'staff_members.user_id',
                )
                ->where(
                    'staff_members.active',
                    true,
                )
                ->orderBy(
                    'staff_members.name',
                )
                ->get([
                    'staff_members.id',
                    'staff_members.user_id',
                    'staff_members.name',
                    'staff_members.job_title',
                    'staff_members.department_id',
                    'departments.name as department',
                    'users.email',
                ])
                ->map(
                    fn (
                        object $member,
                    ): array => [
                        'id' => (int) $member->id,

                        'user_id' => $member->user_id !== null
                            ? (int) $member->user_id
                            : null,

                        'name' => $member->name,

                        'email' => $member->email,

                        'job_title' => $member->job_title,

                        'department' => $member->department,

                        'department_id' => $member->department_id !== null
                            ? (int) $member->department_id
                            : null,
                    ],
                )
                ->values();

        $projects =
            TaskProject::query()
                ->where(
                    'status',
                    '!=',
                    'archived',
                )
                ->orderBy(
                    'name',
                )
                ->get()
                ->map(
                    fn (
                        TaskProject $project,
                    ): array => [
                        'id' => $project->id,

                        'name' => $project->name,

                        'description' => $project->description,

                        'color' => $project->accent
                            ?: 'blue',

                        'starts_on' => $project
                            ->starts_on
                            ?->toDateString(),

                        'due_on' => $project
                            ->due_on
                            ?->toDateString(),
                    ],
                )
                ->values();

        $teams = collect();

        /*
         * A freshly pulled application can briefly run before migrations have
         * been applied. Team hierarchy support is also optional until its
         * migration is present.
         */
        if (
            TaskAccess::allowed(
                'teams.view',
                $request->user(),
            )
        ) {
            $teamQuery =
                TaskTeam::query()
                    ->with([
                        'department:id,name',
                        'leader:id,name,job_title',
                        'members:id,name,job_title,department_id,user_id',
                        'projects:id,name,description,accent',
                    ])
                    ->orderBy(
                        'name',
                    );

            $teamQuery
                ->with(
                    'parent:id,name',
                )
                ->withCount(
                    'children',
                );

            $scopeIds =
                app(TaskTeamDirectory::class)->teamScopeIds(
                    $request,
                );

            if ($scopeIds !== null) {
                if ($scopeIds === []) {
                    $teamQuery->whereRaw(
                        '1 = 0',
                    );
                } else {
                    $teamQuery->whereIn(
                        'id',
                        $scopeIds,
                    );
                }
            }

            $teams =
                $teamQuery
                    ->get()
                    ->map(
                        fn (
                            TaskTeam $team,
                        ): array => app(TaskTeamDirectory::class)->serializeTeam(
                            $team,
                        ),
                    )
                    ->values();
        }

        $events =
            $visibleTaskIds->isEmpty()
            ? collect()
            : DB::table(
                'task_activity_logs',
            )
                ->leftJoin(
                    'users',
                    'users.id',
                    '=',
                    'task_activity_logs.user_id',
                )
                ->whereIn(
                    'task_activity_logs.task_id',
                    $visibleTaskIds,
                )
                ->latest(
                    'task_activity_logs.id',
                )
                ->limit(
                    100,
                )
                ->get([
                    'task_activity_logs.id',
                    'task_activity_logs.task_id',
                    'task_activity_logs.user_id',
                    'task_activity_logs.action',
                    'task_activity_logs.created_at',
                    'users.name',
                ])
                ->map(
                    fn (
                        object $event,
                    ): array => [
                        'id' => (int) $event->id,

                        'task_id' => $event->task_id !== null
                            ? (int) $event->task_id
                            : null,

                        'user_id' => $event->user_id !== null
                            ? (int) $event->user_id
                            : null,

                        'name' => $event->name
                            ?? 'System',

                        'action' => $this->browserAction(
                            $event->action,
                        ),

                        'created_at' => (string) $event->created_at,
                    ],
                )
                ->values();

        return response()->json([
            'tasks' => $tasks
                ->map(
                    fn (
                        Task $task,
                    ): array => $this->serializeWorkspaceTask(
                        $task,
                    ),
                )
                ->values(),

            'members' => $members,

            'projects' => $projects,

            'events' => $events,

            'teams' => $teams,

            'permissions' => $this->browserPermissions(
                $request,
            ),
        ]);
    }

    /**
     * Convert one persisted task into the consolidated browser task contract.
     *
     * @return array<string, mixed>
     */
    public function serializeWorkspaceTask(
        Task $task,
    ): array {
        return app(TaskSerializers::class)->serializeWorkspaceTask($task);
    }

    /**
     * Build the detailed browser payload for one task.
     *
     * @return array<string, mixed>
     */
    public function taskDetailPayload(
        Task $task,
    ): array {
        return app(TaskDetailPayloads::class)->taskDetailPayload($task);
    }

    /**
     * Translate server-side Task Management capabilities into the permission
     * keys consumed by the consolidated browser surface.
     *
     * @return list<string>
     */
    public function browserPermissions(
        Request $request,
    ): array {
        return app(TaskDetailPayloads::class)->browserPermissions($request);
    }

    /**
     * Normalize activity names used by the old backend into the current UI
     * vocabulary.
     */
    public function browserAction(
        string $action,
    ): string {
        return app(TaskDetailPayloads::class)->browserAction($action);
    }

    /**
     * Convert one task into the browser contract.
     *
     * @return array<string, mixed>
     */
    public function serializeTask(
        Task $task,
        bool $detailed = false,
    ): array {
        return app(TaskSerializers::class)->serializeTask($task, $detailed);
    }
}
