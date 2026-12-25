<?php

namespace App\Services\Tasks\Teams;

use App\Models\Department;
use App\Models\TaskTeam;
use App\Services\Tasks\TaskTeamDirectory;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Moves members between teams and deletes teams.
 */
class TeamMembership
{
    /**
     * Move one non-lead member between teams in the same department.
     */
    public function transferTeamMember(
        Request $request,
        string $team,
    ): JsonResponse {
        $source =
            TaskTeam::query()
                ->with([
                    'members:id',
                ])
                ->findOrFail(
                    $team,
                );

        app(TaskTeamDirectory::class)->authorizeTeamAction(
            $source,
            'teams.members.manage',
            $request,
        );

        $tenant =
            app(
                TenantContext::class,
            );

        $data =
            $request->validate([
                'staff_member_id' => [
                    'required',
                    'integer',

                    Rule::exists(
                        'staff_members',
                        'id',
                    )->where(
                        'organization_id',
                        $tenant->id(),
                    ),
                ],

                'target_team_id' => [
                    'required',
                    'integer',

                    Rule::exists(
                        'task_teams',
                        'id',
                    )->where(
                        'organization_id',
                        $tenant->id(),
                    )->whereNull(
                        'deleted_at',
                    ),
                ],
            ]);

        $staffId =
            (int) $data['staff_member_id'];

        abort_if(
            (int) $source->leader_staff_member_id ===
                $staffId,
            422,
            'Assign another team lead before moving the current lead.',
        );

        abort_unless(
            $source
                ->members
                ->contains(
                    'id',
                    $staffId,
                ),
            422,
            'This employee is not a member of the source team.',
        );

        abort_if(
            (int) $data['target_team_id'] ===
                (int) $source->id,
            422,
            'Choose a different target team.',
        );

        $target =
            TaskTeam::query()
                ->withCount(
                    'members',
                )
                ->findOrFail(
                    (int) $data['target_team_id'],
                );

        app(TaskTeamDirectory::class)->authorizeTeamAction(
            $target,
            'teams.members.manage',
            $request,
        );

        abort_unless(
            (int) $target->department_id ===
                (int) $source->department_id,
            422,
            'Members can only move between teams in the same department.',
        );

        abort_if(
            $target->members_count >=
                $target->capacity,
            422,
            'The target team has reached its member capacity.',
        );

        DB::transaction(
            function () use (
                $source,
                $target,
                $tenant,
                $staffId,
            ): void {
                $source
                    ->members()
                    ->detach(
                        $staffId,
                    );

                $target
                    ->members()
                    ->syncWithoutDetaching([
                        $staffId => [
                            'organization_id' => $tenant->id(),
                        ],
                    ]);
            },
            3,
        );

        return response()->json([
            'transferred' => true,
        ]);
    }

    /**
     * Archive a team only after its child teams have been moved or archived.
     */
    public function destroyTeam(
        Request $request,
        string $team,
    ): JsonResponse {
        $item =
            TaskTeam::findOrFail(
                $team,
            );

        app(TaskTeamDirectory::class)->authorizeTeamAction(
            $item,
            'teams.archive',
            $request,
        );

        abort_if(
            $item
                ->children()
                ->exists(),
            422,
            'Move or archive the child teams before archiving this team.',
        );

        $item->delete();

        return response()->json([
            'archived' => true,
        ]);
    }
}
