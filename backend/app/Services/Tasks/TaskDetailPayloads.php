<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Support\TaskAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Task detail payload and the permissions and actions offered on a task.
 */
class TaskDetailPayloads
{
    /**
     * Build the detailed browser payload for one task.
     *
     * @return array<string, mixed>
     */
    public function taskDetailPayload(
        Task $task,
    ): array {
        $comments =
            DB::table(
                'task_comments',
            )
                ->join(
                    'users',
                    'users.id',
                    '=',
                    'task_comments.user_id',
                )
                ->where(
                    'task_comments.task_id',
                    $task->id,
                )
                ->orderBy(
                    'task_comments.created_at',
                )
                ->get([
                    'task_comments.id',
                    'task_comments.body',
                    'task_comments.created_at',
                    'users.name',
                ])
                ->map(
                    fn (
                        object $comment,
                    ): array => [
                        'id' => (int) $comment->id,

                        'name' => $comment->name,

                        'body' => $comment->body,

                        'created_at' => (string) $comment->created_at,
                    ],
                )
                ->values();

        $attachments =
            DB::table(
                'task_attachments',
            )
                ->where(
                    'task_id',
                    $task->id,
                )
                ->latest()
                ->get()
                ->map(
                    fn (
                        object $file,
                    ): array => [
                        'id' => (int) $file->id,

                        'name' => $file->original_name,

                        'size' => (int) $file->size,

                        'url' => '/api/task-management/tasks/'
                            .$task->id
                            .'/attachments/'
                            .$file->id,
                    ],
                )
                ->values();

        $events =
            DB::table(
                'task_activity_logs',
            )
                ->leftJoin(
                    'users',
                    'users.id',
                    '=',
                    'task_activity_logs.user_id',
                )
                ->where(
                    'task_activity_logs.task_id',
                    $task->id,
                )
                ->latest(
                    'task_activity_logs.id',
                )
                ->limit(
                    50,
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

        return [
            'task' => app(TaskSerializers::class)->serializeWorkspaceTask(
                $task,
            ),

            'comments' => $comments,

            'attachments' => $attachments,

            'events' => $events,
        ];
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
        $permissions = [
            'tasks.dashboard',
            'tasks.view',
            'tasks.projects.view',
            'tasks.update',
        ];

        if (
            TaskAccess::allowed(
                'tasks.create',
            )
        ) {
            $permissions[] =
                'tasks.create';
        }

        if (
            TaskAccess::allowed(
                'tasks.assign_all',
            )
            || TaskAccess::allowed(
                'tasks.assign_team',
            )
            || TaskAccess::currentStaff(
                $request->user(),
            )
        ) {
            $permissions[] =
                'tasks.assign';
        }

        if (
            TaskAccess::allowed(
                'tasks.projects_manage',
            )
            || TaskAccess::allowed(
                'tasks.projects.manage',
            )
        ) {
            $permissions[] =
                'tasks.projects.manage';
        }

        if (
            TaskAccess::canViewTeam()
        ) {
            $permissions[] =
                'tasks.team';
        }

        foreach (
            [
                'teams.view',
                'teams.create',
                'teams.update',
                'teams.archive',
                'teams.members.manage',
                'teams.lead.manage',
                'teams.projects.manage',
                'teams.subteams.create',
                'teams.subteams.manage',
                'teams.move',
                'teams.view_workload',
            ] as $teamPermission
        ) {
            if (
                TaskAccess::allowed(
                    $teamPermission,
                    $request->user(),
                )
            ) {
                $permissions[] =
                    $teamPermission;
            }
        }

        if (
            TaskAccess::allowed(
                'tasks.view_all',
            )
        ) {
            $permissions[] =
                'tasks.view_all';
        }

        if (
            TaskAccess::allowed(
                'tasks.archive',
            )
        ) {
            $permissions[] =
                'tasks.delete';
        }

        return array_values(
            array_unique(
                $permissions,
            ),
        );
    }

    /**
     * Normalize activity names used by the old backend into the current UI
     * vocabulary.
     */
    public function browserAction(
        string $action,
    ): string {
        return match ($action) {
            'attachment.uploaded' => 'attachment_added',

            'subtask.created',
            'subtask.updated' => 'updated',

            default => $action,
        };
    }
}
