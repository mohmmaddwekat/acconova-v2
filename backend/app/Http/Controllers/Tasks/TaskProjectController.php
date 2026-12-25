<?php

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\SaveTaskProject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\ManageTaskProjectRequest;
use App\Http\Requests\Tasks\StoreTaskProjectRequest;
use App\Http\Requests\Tasks\UpdateTaskProjectRequest;
use App\Models\Task;
use App\Models\TaskProject;
use App\Support\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manage task projects: list, create, rename and delete.
 */
class TaskProjectController extends Controller
{
    /**
     * Return projects with real task counters.
     */
    public function projects(
        Request $request,
    ): JsonResponse {
        $projects =
            TaskProject::query()
                ->where(
                    'status',
                    '!=',
                    'archived',
                )
                ->withCount([
                    'tasks as tasks_total' => fn (
                        Builder $query,
                    ) => TaskAccess::applyVisible(
                        $query->operational(),
                        $request->user(),
                    ),

                    'tasks as tasks_completed' => fn (
                        Builder $query,
                    ) => TaskAccess::applyVisible(
                        $query
                            ->operational()
                            ->where(
                                'status',
                                'completed',
                            ),
                        $request->user(),
                    ),

                    'tasks as tasks_overdue' => fn (
                        Builder $query,
                    ) => TaskAccess::applyVisible(
                        $query
                            ->operational()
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
                            ),
                        $request->user(),
                    ),
                ])
                ->orderBy(
                    'name',
                )
                ->get();

        return response()->json([
            'projects' => $projects,
        ]);
    }

    /**
     * Create one task project.
     */
    public function storeProject(StoreTaskProjectRequest $request, SaveTaskProject $save): JsonResponse
    {
        return response()->json(['project' => $save->create($request->validated(), (int) $request->user()->id)], 201);
    }

    /**
     * Update one task project.
     */
    public function updateProject(UpdateTaskProjectRequest $request, string $project, SaveTaskProject $save): JsonResponse
    {
        return response()->json(['project' => $save->update($request->project(), $request->validated())]);
    }

    /**
     * Archive a project only when no active task still depends on it.
     */
    public function destroyProject(ManageTaskProjectRequest $request, string $project, SaveTaskProject $save): JsonResponse
    {
        $save->delete($request->project());

        return response()->json(['deleted' => true]);
    }
}
