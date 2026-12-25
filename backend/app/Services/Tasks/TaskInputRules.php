<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Validation rules and normalization for task input, lifecycle changes, assignees and subtasks.
 */
class TaskInputRules
{
    /**
     * Convert the current browser payload into the persisted task schema.
     *
     * Tags and visibility are intentionally ignored here because the current
     * database schema has no durable columns for them.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function normalizeBrowserPayload(
        array $payload,
    ): array {
        $normalized = [];

        foreach (
            [
                'title',
                'description',
                'progress',
                'starts_on',
                'due_on',
            ] as $field
        ) {
            if (
                array_key_exists(
                    $field,
                    $payload,
                )
            ) {
                $normalized[$field] =
                    $payload[$field];
            }
        }

        if (
            array_key_exists(
                'project_id',
                $payload,
            )
        ) {
            $normalized['task_project_id'] =
                $payload['project_id'];
        }

        if (
            array_key_exists(
                'assignees',
                $payload,
            )
        ) {
            $assignees =
                collect(
                    is_array(
                        $payload['assignees']
                    )
                        ? $payload['assignees']
                        : [],
                )
                    ->map(
                        fn (
                            mixed $id,
                        ): int => (int) $id,
                    )
                    ->filter(
                        fn (
                            int $id,
                        ): bool => $id > 0,
                    )
                    ->unique()
                    ->values()
                    ->all();

            $normalized['assignee_ids'] =
                $assignees;

            $normalized['primary_assignee_id'] =
                $assignees[0]
                ?? null;
        }

        if (
            array_key_exists(
                'checklist',
                $payload,
            )
        ) {
            $normalized['subtasks'] =
                collect(
                    is_array(
                        $payload['checklist']
                    )
                        ? $payload['checklist']
                        : [],
                )
                    ->map(
                        fn (
                            mixed $item,
                        ): array => [
                            'title' => is_array(
                                $item,
                            )
                                ? (string) (
                                    $item['title']
                                    ?? ''
                                )
                                : '',

                            'is_completed' => is_array(
                                $item,
                            )
                                ? (bool) (
                                    $item['done']
                                    ?? false
                                )
                                : false,
                        ],
                    )
                    ->filter(
                        fn (
                            array $item,
                        ): bool => trim(
                            $item['title'],
                        ) !== '',
                    )
                    ->values()
                    ->all();
        }

        if (
            array_key_exists(
                'estimated_hours',
                $payload,
            )
        ) {
            $hours =
                max(
                    0,
                    (float) $payload['estimated_hours'],
                );

            $normalized['estimated_minutes'] =
                $hours > 0
                ? (int) round(
                    $hours
                        * 60,
                )
                : null;
        }

        if (
            array_key_exists(
                'status',
                $payload,
            )
        ) {
            $normalized['status'] =
                match ($payload['status']) {
                    'idea' => 'todo',

                    'in_progress',
                    'review',
                    'completed' => $payload['status'],

                    default => $payload['status'],
                };
        }

        if (
            array_key_exists(
                'priority',
                $payload,
            )
        ) {
            $normalized['priority'] =
                match ($payload['priority']) {
                    'medium' => 'normal',

                    'high',
                    'low' => $payload['priority'],

                    default => $payload['priority'],
                };
        }

        return $normalized;
    }

    /**
     * Return reusable validation rules for task creation and editing.
     *
     * @return array<string, mixed>
     */
    public function taskRules(
        bool $partial = false,
    ): array {
        $prefix =
            $partial
            ? 'sometimes'
            : 'required';

        return [
            'title' => [
                $prefix,
                'string',
                'max:220',
            ],

            'description' => [
                'nullable',
                'string',
                'max:10000',
            ],

            'task_project_id' => [
                $partial
                    ? 'sometimes'
                    : 'required',
                'integer',

                Rule::exists(
                    'task_projects',
                    'id',
                )
                    ->where(
                        'organization_id',
                        app(
                            TenantContext::class,
                        )->id(),
                    )
                    ->whereNull(
                        'deleted_at',
                    )
                    ->whereNot(
                        'status',
                        'archived',
                    ),
            ],

            'department_id' => [
                'nullable',
                'integer',

                Rule::exists(
                    'departments',
                    'id',
                )->where(
                    'organization_id',
                    app(
                        TenantContext::class,
                    )->id(),
                ),
            ],

            'primary_assignee_id' => [
                'nullable',
                'integer',

                Rule::exists(
                    'staff_members',
                    'id',
                )->where(
                    'organization_id',
                    app(
                        TenantContext::class,
                    )->id(),
                ),
            ],

            'assignee_ids' => [
                'sometimes',
                'array',
                'max:50',
            ],

            'assignee_ids.*' => [
                'integer',
                'distinct',

                Rule::exists(
                    'staff_members',
                    'id',
                )->where(
                    'organization_id',
                    app(
                        TenantContext::class,
                    )->id(),
                ),
            ],

            'status' => [
                $partial
                    ? 'sometimes'
                    : 'nullable',

                Rule::in([
                    'backlog',
                    'todo',
                    'in_progress',
                    'review',
                    'completed',
                    'cancelled',
                ]),
            ],

            'priority' => [
                $partial
                    ? 'sometimes'
                    : 'nullable',

                Rule::in([
                    'low',
                    'normal',
                    'high',
                    'urgent',
                ]),
            ],

            'progress' => [
                'sometimes',
                'integer',
                'min:0',
                'max:100',
            ],

            'starts_on' => [
                $partial
                    ? 'sometimes'
                    : 'required',
                'date_format:Y-m-d',
            ],

            'due_on' => [
                $partial
                    ? 'sometimes'
                    : 'required',
                'date_format:Y-m-d',
                'after_or_equal:starts_on',
            ],

            'estimated_minutes' => [
                $partial
                    ? 'sometimes'
                    : 'required',
                'integer',
                'min:1',
                'max:525600',
            ],

            'requires_approval' => [
                'sometimes',
                'boolean',
            ],

            'subtasks' => [
                'sometimes',
                'array',
                'max:100',
            ],

            'subtasks.*.title' => [
                'required',
                'string',
                'max:220',
            ],

            'subtasks.*.is_completed' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    /**
     * Normalize lifecycle values before persisting a task.
     *
     * @param  array<string, mixed>  $payload
     */
    public function normalizeLifecycle(
        array &$payload,
        ?Task $existing = null,
    ): void {
        $status =
            $payload['status']
            ?? $existing?->status
            ?? 'todo';

        $payload['status'] =
            $status;

        $payload['priority'] ??=
            $existing?->priority
            ?? 'normal';

        if (
            $status ===
            'completed'
        ) {
            $payload['progress'] =
                100;

            $payload['completed_at'] =
                $existing?->completed_at
                ?? now();

            return;
        }

        if (
            array_key_exists(
                'status',
                $payload,
            )
        ) {
            $payload['completed_at'] =
                null;
        }
    }

    /**
     * Sync task assignees while preserving tenant identity on the pivot table.
     *
     * @param  list<int>  $ids
     */
    public function syncAssignees(
        Task $task,
        array $ids,
    ): void {
        $sync =
            collect(
                $ids,
            )->mapWithKeys(
                fn (
                    int $id,
                ): array => [
                    $id => [
                        'organization_id' => app(
                            TenantContext::class,
                        )->id(),
                    ],
                ],
            )->all();

        $task
            ->assignees()
            ->sync(
                $sync,
            );
    }

    /**
     * Replace the editable checklist for one task.
     *
     * @param  list<array<string, mixed>>  $subtasks
     */
    public function replaceSubtasks(
        Task $task,
        array $subtasks,
    ): void {
        DB::table(
            'task_subtasks',
        )
            ->where(
                'task_id',
                $task->id,
            )
            ->delete();

        foreach (
            array_values(
                $subtasks,
            ) as $position => $subtask
        ) {
            DB::table(
                'task_subtasks',
            )->insert([
                'organization_id' => app(
                    TenantContext::class,
                )->id(),

                'task_id' => $task->id,

                'title' => $subtask['title'],

                'is_completed' => $subtask['is_completed']
                    ?? false,

                'position' => $position,

                'created_at' => now(),

                'updated_at' => now(),
            ]);
        }
    }
}
