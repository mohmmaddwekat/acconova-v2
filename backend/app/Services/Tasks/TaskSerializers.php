<?php

namespace App\Services\Tasks;

use App\Models\StaffMember;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Serializes tasks for the workspace board and lists.
 */
class TaskSerializers
{
    /**
     * Convert one persisted task into the consolidated browser task contract.
     *
     * @return array<string, mixed>
     */
    public function serializeWorkspaceTask(
        Task $task,
    ): array {
        $task->loadMissing([
            'project:id,name,accent',
            'department:id,name',
            'primaryAssignee:id,name,user_id',
            'assignees:id,name,user_id,department_id',
        ]);

        $checklist =
            DB::table(
                'task_subtasks',
            )
                ->where(
                    'task_id',
                    $task->id,
                )
                ->orderBy(
                    'position',
                )
                ->orderBy(
                    'id',
                )
                ->get([
                    'title',
                    'is_completed',
                ])
                ->map(
                    fn (
                        object $item,
                    ): array => [
                        'title' => $item->title,

                        'done' => (bool) $item->is_completed,
                    ],
                )
                ->values()
                ->all();

        return [
            'id' => $task->id,

            'title' => $task->title,

            'description' => $task->description,

            'project_id' => $task->task_project_id !== null
                ? (int) $task->task_project_id
                : null,

            'status' => match ($task->status) {
                'in_progress' => 'in_progress',

                'review' => 'review',

                'completed' => 'completed',

                default => 'idea',
            },

            'priority' => match ($task->priority) {
                'urgent',
                'high' => 'high',

                'low' => 'low',

                default => 'medium',
            },

            'visibility' => 'workspace',

            'assignees' => $task
                ->assignees
                ->pluck(
                    'id',
                )
                ->map(
                    fn (
                        mixed $id,
                    ): int => (int) $id,
                )
                ->values()
                ->all(),

            'checklist' => $checklist,

            'tags' => [],

            'progress' => (int) $task->progress,

            'starts_on' => $task
                ->starts_on
                ?->toDateString(),

            'due_on' => $task
                ->due_on
                ?->toDateString(),

            'estimated_hours' => $task->estimated_minutes
                ? round(
                    $task->estimated_minutes
                        / 60,
                    2,
                )
                : 0,

            'revision' => $task
                ->updated_at
                ?->getTimestamp()
                ?? 1,

            'created_at' => $task
                ->created_at
                ?->toIso8601String()
                ?? '',

            'updated_at' => $task
                ->updated_at
                ?->toIso8601String(),

            'comments_count' => DB::table(
                'task_comments',
            )
                ->where(
                    'task_id',
                    $task->id,
                )
                ->count(),

            'attachments_count' => DB::table(
                'task_attachments',
            )
                ->where(
                    'task_id',
                    $task->id,
                )
                ->count(),
        ];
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
        $task->loadMissing([
            'project:id,name',
            'department:id,name',
            'primaryAssignee:id,name',
            'assignees:id,name',
        ]);

        return [
            'id' => $task->id,

            'title' => $task->title,

            'description' => $task->description,

            'status' => $task->status,

            'priority' => $task->priority,

            'progress' => $task->progress,

            'starts_on' => $task
                ->starts_on
                ?->toDateString(),

            'due_on' => $task
                ->due_on
                ?->toDateString(),

            'estimated_minutes' => $task->estimated_minutes,

            'requires_approval' => $task->requires_approval,

            'created_at' => $task
                ->created_at
                ?->toIso8601String(),

            'updated_at' => $task
                ->updated_at
                ?->toIso8601String(),

            'overdue' => $task->due_on
                && ! in_array(
                    $task->status,
                    [
                        'completed',
                        'cancelled',
                    ],
                    true,
                )
                && $task
                    ->due_on
                    ->isBefore(
                        today(),
                    ),

            'project' => $task->project
                ? [
                    'id' => $task
                        ->project
                        ->id,

                    'name' => $task
                        ->project
                        ->name,
                ]
                : null,

            'department' => $task->department
                ? [
                    'id' => $task
                        ->department
                        ->id,

                    'name' => $task
                        ->department
                        ->name,
                ]
                : null,

            'primary_assignee' => $task->primaryAssignee
                ? [
                    'id' => $task
                        ->primaryAssignee
                        ->id,

                    'name' => $task
                        ->primaryAssignee
                        ->name,
                ]
                : null,

            'assignees' => $task
                ->assignees
                ->map(
                    fn (
                        StaffMember $member,
                    ): array => [
                        'id' => $member->id,

                        'name' => $member->name,
                    ],
                )
                ->values(),

            'creator' => $detailed
                && $task->relationLoaded(
                    'creator',
                )
                && $task->creator
                ? [
                    'id' => $task
                        ->creator
                        ->id,

                    'name' => $task
                        ->creator
                        ->name,

                    'email' => $task
                        ->creator
                        ->email,
                ]
                : null,
        ];
    }
}
