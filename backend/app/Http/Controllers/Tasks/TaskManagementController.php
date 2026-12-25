<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\Tasks\TaskActivityLog;
use App\Services\Tasks\TaskDashboardScreen;
use App\Services\Tasks\TaskIndexScreen;
use App\Services\Tasks\TaskTeamDirectory;
use App\Services\Tasks\TaskWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Response as InertiaResponse;

class TaskManagementController extends Controller
{
    public function __construct(
        private readonly TaskTeamDirectory $teamDirectory,
        private readonly TaskActivityLog $taskActivityLog,
    ) {}

    /**
     * Render the current Task Management page using the consolidated React
     * surface. The view is inferred from the matched URL so route definitions
     * can share this single controller action.
     */
    public function page(
        Request $request,
    ): InertiaResponse {
        return app(TaskDashboardScreen::class)->page($request);
    }

    /**
     * Return options and permissions required by all Task Management pages.
     */
    public function meta(
        Request $request,
    ): JsonResponse {
        return app(TaskDashboardScreen::class)->meta($request);
    }

    /**
     * Return real dashboard metrics from tasks visible to the current account.
     */
    public function dashboard(
        Request $request,
    ): JsonResponse {
        return app(TaskDashboardScreen::class)->dashboard($request);
    }

    /**
     * Return either the consolidated Task Management workspace payload or the
     * legacy paginated task list, depending on the matched API endpoint.
     */
    public function index(
        Request $request,
    ): JsonResponse {
        return app(TaskIndexScreen::class)->index($request);
    }

    /**
     * Return one task using the consolidated browser contract.
     */
    public function show(
        Request $request,
        string $task,
    ): JsonResponse {
        return app(TaskIndexScreen::class)->show($request, $task);
    }

    /**
     * Create one real task from either the current consolidated browser
     * payload or the legacy Task Management payload.
     */
    public function store(
        Request $request,
    ): JsonResponse {
        return app(TaskWriter::class)->store($request);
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
        return app(TaskWriter::class)->update($request, $task);
    }

    /**
     * Archive one task without destroying history.
     */
    public function archive(
        Request $request,
        string $task,
    ): JsonResponse {
        return app(TaskWriter::class)->archive($request, $task);
    }
}
