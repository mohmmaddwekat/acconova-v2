<?php

namespace App\Services\Tasks;

use App\Models\StaffMember;
use App\Models\Task;
use App\Support\TaskAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates, updates and archives tasks.
 */
class TaskWriter
{
    /**
     * Create one real task from either the current consolidated browser
     * payload or the legacy Task Management payload.
     */
    public function store(
        Request $request,
    ): JsonResponse {
        abort_unless(
            TaskAccess::allowed(
                'tasks.create',
            ),
            403,
        );

        $browserPayload =
            $request->hasAny([
                'project_id',
                'assignees',
                'checklist',
                'estimated_hours',
                'visibility',
                'tags',
            ]);

        if ($browserPayload) {
            $request->merge(
                app(TaskInputRules::class)->normalizeBrowserPayload(
                    $request->all(),
                ),
            );
        }

        $data =
            $request->validate(
                app(TaskInputRules::class)->taskRules(),
            );

        $task =
            DB::transaction(
                function () use (
                    $request,
                    $data,
                ): Task {
                    $primary =
                        ! empty($data['primary_assignee_id'])
                        ? StaffMember::findOrFail(
                            $data['primary_assignee_id'],
                        )
                        : TaskAccess::currentStaff(
                            $request->user(),
                        );

                    if ($primary) {
                        abort_unless(
                            TaskAccess::canAssign(
                                $primary,
                                $request->user(),
                            ),
                            403,
                        );
                    }

                    foreach (
                        $data['assignee_ids']
                            ?? [] as $staffId
                    ) {
                        abort_unless(
                            TaskAccess::canAssign(
                                StaffMember::findOrFail(
                                    $staffId,
                                ),
                                $request->user(),
                            ),
                            403,
                        );
                    }

                    $payload =
                        collect(
                            $data,
                        )
                            ->except([
                                'assignee_ids',
                                'subtasks',
                            ])
                            ->toArray();

                    $payload['created_by'] =
                        $request
                            ->user()
                            ->id;

                    $payload['primary_assignee_id'] =
                        $primary?->id;

                    if (
                        empty($payload['department_id'])
                        && $primary
                    ) {
                        $payload['department_id'] =
                            $primary->department_id;
                    }

                    app(TaskInputRules::class)->normalizeLifecycle(
                        $payload,
                    );

                    $task =
                        Task::create(
                            $payload,
                        );

                    $assignees =
                        collect(
                            $data['assignee_ids']
                                ?? [],
                        );

                    if ($primary) {
                        $assignees->push(
                            $primary->id,
                        );
                    }

                    app(TaskInputRules::class)->syncAssignees(
                        $task,
                        $assignees
                            ->unique()
                            ->values()
                            ->all(),
                    );

                    app(TaskInputRules::class)->replaceSubtasks(
                        $task,
                        $data['subtasks']
                            ?? [],
                    );

                    app(TaskActivityLog::class)->log(
                        $task,
                        $request,
                        'created',
                    );

                    return $task;
                },
                3,
            );

        if ($browserPayload) {
            return response()->json([
                'task' => app(TaskWorkspacePayloads::class)->serializeWorkspaceTask(
                    $task->fresh([
                        'project:id,name,accent',
                        'department:id,name',
                        'primaryAssignee:id,name,user_id',
                        'assignees:id,name,user_id,department_id',
                    ]),
                ),
            ], 201);
        }

        return response()->json([
            'task' => app(TaskWorkspacePayloads::class)->serializeTask(
                $task->fresh([
                    'project:id,name',
                    'department:id,name',
                    'primaryAssignee:id,name',
                    'assignees:id,name',
                ]),
            ),
        ], 201);
    }

    /**
     * Update one task when the caller has authority over it.
     *
     * The browser payload is translated into the existing persisted schema so
     * the current UI can operate without a destructive data migration.
     */
    public function update(
        Request $request,
        string $task,
    ): JsonResponse {
        $item =
            Task::findOrFail(
                $task,
            );

        abort_unless(
            TaskAccess::canUpdate(
                $item,
                $request->user(),
            ),
            403,
        );

        $browserPayload =
            $request->hasAny([
                'project_id',
                'assignees',
                'checklist',
                'estimated_hours',
                'visibility',
                'tags',
                'revision',
            ])
            || in_array(
                $request->input(
                    'status',
                ),
                [
                    'idea',
                ],
                true,
            )
            || in_array(
                $request->input(
                    'priority',
                ),
                [
                    'medium',
                ],
                true,
            );

        if ($browserPayload) {
            $request->merge(
                app(TaskInputRules::class)->normalizeBrowserPayload(
                    $request->all(),
                ),
            );
        }

        $data =
            $request->validate(
                app(TaskInputRules::class)->taskRules(
                    true,
                ),
            );

        DB::transaction(
            function () use (
                $request,
                $item,
                $data,
            ): void {
                if (
                    array_key_exists(
                        'primary_assignee_id',
                        $data,
                    )
                    && $data['primary_assignee_id']
                ) {
                    $primary =
                        StaffMember::findOrFail(
                            $data['primary_assignee_id'],
                        );

                    abort_unless(
                        TaskAccess::canAssign(
                            $primary,
                            $request->user(),
                        )
                            || (int) $item->primary_assignee_id ===
                            $primary->id,
                        403,
                    );
                }

                if (
                    array_key_exists(
                        'assignee_ids',
                        $data,
                    )
                ) {
                    foreach (
                        $data['assignee_ids'] as $staffId
                    ) {
                        $staff =
                            StaffMember::findOrFail(
                                $staffId,
                            );

                        abort_unless(
                            TaskAccess::canAssign(
                                $staff,
                                $request->user(),
                            )
                                || $item
                                    ->assignees()
                                    ->where(
                                        'staff_members.id',
                                        $staff->id,
                                    )
                                    ->exists(),
                            403,
                        );
                    }
                }

                $payload =
                    collect(
                        $data,
                    )
                        ->except([
                            'assignee_ids',
                            'subtasks',
                        ])
                        ->toArray();

                if (
                    array_key_exists(
                        'primary_assignee_id',
                        $payload,
                    )
                    && $payload['primary_assignee_id']
                    && empty($payload['department_id'])
                ) {
                    $primary =
                        StaffMember::find(
                            $payload['primary_assignee_id'],
                        );

                    if ($primary) {
                        $payload['department_id'] =
                            $primary->department_id;
                    }
                }

                app(TaskInputRules::class)->normalizeLifecycle(
                    $payload,
                    $item,
                );

                $item->update(
                    $payload,
                );

                if (
                    array_key_exists(
                        'assignee_ids',
                        $data,
                    )
                ) {
                    $ids =
                        collect(
                            $data['assignee_ids'],
                        );

                    if (
                        $item->primary_assignee_id
                    ) {
                        $ids->push(
                            $item->primary_assignee_id,
                        );
                    }

                    app(TaskInputRules::class)->syncAssignees(
                        $item,
                        $ids
                            ->unique()
                            ->values()
                            ->all(),
                    );
                }

                if (
                    array_key_exists(
                        'subtasks',
                        $data,
                    )
                ) {
                    app(TaskInputRules::class)->replaceSubtasks(
                        $item,
                        $data['subtasks'],
                    );
                }

                app(TaskActivityLog::class)->log(
                    $item,
                    $request,
                    'updated',
                );
            },
            3,
        );

        if ($browserPayload) {
            return response()->json([
                'task' => app(TaskWorkspacePayloads::class)->serializeWorkspaceTask(
                    $item->fresh([
                        'project:id,name,accent',
                        'department:id,name',
                        'primaryAssignee:id,name,user_id',
                        'assignees:id,name,user_id,department_id',
                    ]),
                ),
            ]);
        }

        return response()->json([
            'task' => app(TaskWorkspacePayloads::class)->serializeTask(
                $item->fresh([
                    'project:id,name',
                    'department:id,name',
                    'primaryAssignee:id,name',
                    'assignees:id,name',
                ]),
            ),
        ]);
    }

    /**
     * Archive one task without destroying history.
     */
    public function archive(
        Request $request,
        string $task,
    ): JsonResponse {
        abort_unless(
            TaskAccess::allowed(
                'tasks.archive',
            ),
            403,
        );

        $item =
            Task::findOrFail(
                $task,
            );

        $item->update([
            'archived_at' => now(),
        ]);

        app(TaskActivityLog::class)->log(
            $item,
            $request,
            'archived',
        );

        return response()->json([
            'archived' => true,
        ]);
    }
}
