<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Support\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Task list with filters and pagination.
 */
class TaskIndexScreen
{
    /**
     * Return either the consolidated Task Management workspace payload or the
     * legacy paginated task list, depending on the matched API endpoint.
     */
    public function index(
        Request $request,
    ): JsonResponse {
        if (
            $request->is(
                'api/task-management',
            )
        ) {
            return app(TaskWorkspacePayloads::class)->workspaceData(
                $request,
            );
        }

        $filters =
            $request->validate([
                'search' => [
                    'nullable',
                    'string',
                    'max:150',
                ],

                'status' => [
                    'nullable',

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
                    'nullable',

                    Rule::in([
                        'low',
                        'normal',
                        'high',
                        'urgent',
                    ]),
                ],

                'department_id' => [
                    'nullable',
                    'integer',
                ],

                'project_id' => [
                    'nullable',
                    'integer',
                ],

                'assignee_id' => [
                    'nullable',
                    'integer',
                ],

                'overdue' => [
                    'nullable',
                    'boolean',
                ],

                'per_page' => [
                    'nullable',
                    'integer',
                    'min:10',
                    'max:100',
                ],
            ]);

        $query =
            TaskAccess::applyVisible(
                Task::query()
                    ->operational()
                    ->with([
                        'project:id,name',
                        'department:id,name',
                        'primaryAssignee:id,name',
                        'assignees:id,name',
                    ]),
                $request->user(),
            );

        if (
            ! empty($filters['search'])
        ) {
            $search =
                $filters['search'];

            $query->where(
                function (
                    Builder $builder,
                ) use (
                    $search,
                ): void {
                    $builder
                        ->where(
                            'title',
                            'like',
                            '%'
                                .$search
                                .'%',
                        )
                        ->orWhere(
                            'description',
                            'like',
                            '%'
                                .$search
                                .'%',
                        );
                },
            );
        }

        foreach (
            [
                'status',
                'priority',
                'department_id',
            ] as $field
        ) {
            if (
                isset(
                    $filters[$field],
                )
                && $filters[$field] !==
                ''
            ) {
                $query->where(
                    $field,
                    $filters[$field],
                );
            }
        }

        if (
            isset(
                $filters['project_id'],
            )
        ) {
            $query->where(
                'task_project_id',
                $filters['project_id'],
            );
        }

        if (
            isset(
                $filters['assignee_id'],
            )
        ) {
            $assignee =
                (int) $filters['assignee_id'];

            $query->where(
                function (
                    Builder $builder,
                ) use (
                    $assignee,
                ): void {
                    $builder
                        ->where(
                            'primary_assignee_id',
                            $assignee,
                        )
                        ->orWhereHas(
                            'assignees',
                            fn (
                                Builder $assignees,
                            ) => $assignees->where(
                                'staff_members.id',
                                $assignee,
                            ),
                        );
                },
            );
        }

        if (
            $request->boolean(
                'overdue',
            )
        ) {
            $query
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
                );
        }

        $page =
            $query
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
                ->latest(
                    'id',
                )
                ->paginate(
                    $filters['per_page']
                        ?? 30,
                );

        $page->setCollection(
            $page
                ->getCollection()
                ->map(
                    fn (
                        Task $task,
                    ): array => app(TaskWorkspacePayloads::class)->serializeTask(
                        $task,
                    ),
                ),
        );

        return response()->json([
            'data' => $page,
        ]);
    }

    /**
     * Return one task using the consolidated browser contract.
     */
    public function show(
        Request $request,
        string $task,
    ): JsonResponse {
        $item =
            TaskAccess::applyVisible(
                Task::query()
                    ->with([
                        'project:id,name,accent',
                        'department:id,name',
                        'primaryAssignee:id,name,user_id',
                        'assignees:id,name,user_id,department_id',
                        'creator:id,name,email',
                    ])
                    ->withCount([
                        'assignees',
                    ]),
                $request->user(),
            )->findOrFail(
                $task,
            );

        return response()->json(
            app(TaskWorkspacePayloads::class)->taskDetailPayload(
                $item,
            ),
        );
    }
}
