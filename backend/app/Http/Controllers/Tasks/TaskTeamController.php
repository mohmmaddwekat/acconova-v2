<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Task;
use App\Services\Tasks\TaskTeamDirectory;
use App\Services\Tasks\Teams\TeamCreator;
use App\Services\Tasks\Teams\TeamMembership;
use App\Services\Tasks\Teams\TeamUpdater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manage task teams: hierarchy, members, transfers and department summaries.
 */
class TaskTeamController extends Controller
{
    public function __construct(private readonly TaskTeamDirectory $teamDirectory) {}

    /**
     * Return workload analytics for a permitted team manager.
     */
    public function team(
        Request $request,
    ): JsonResponse {
        return app(TeamCreator::class)->team($request);
    }

    /**
     * Create a top-level team or a child team inside the permitted hierarchy.
     */
    public function storeTeam(
        Request $request,
    ): JsonResponse {
        return app(TeamCreator::class)->storeTeam($request);
    }

    /**
     * Update team details, hierarchy, members, lead, or linked projects.
     */
    public function updateTeam(
        Request $request,
        string $team,
    ): JsonResponse {
        return app(TeamUpdater::class)->updateTeam($request, $team);
    }

    /**
     * Move one non-lead member between teams in the same department.
     */
    public function transferTeamMember(
        Request $request,
        string $team,
    ): JsonResponse {
        return app(TeamMembership::class)->transferTeamMember($request, $team);
    }

    /**
     * Archive a team only after its child teams have been moved or archived.
     */
    public function destroyTeam(
        Request $request,
        string $team,
    ): JsonResponse {
        return app(TeamMembership::class)->destroyTeam($request, $team);
    }

    /**
     * Return department summary cards and performance totals.
     */
    public function departmentsSummary(
        Request $request,
    ): JsonResponse {
        return app(TeamCreator::class)->departmentsSummary($request);
    }
}
