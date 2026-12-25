<?php

namespace App\Services\Tasks\Teams;

use App\Models\Department;
use App\Models\StaffMember;
use App\Models\Task;
use App\Models\TaskTeam;
use App\Services\Tasks\TaskTeamDirectory;
use App\Support\TaskAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lists and creates task teams.
 */
class TeamCreator
{
    /**
     * Return workload analytics for a permitted team manager.
     */
    public function team(
        Request $request,
    ): JsonResponse {
        abort_unless(
            TaskAccess::canViewTeam(),
            403,
        );

        $canViewAll =
            TaskAccess::allowed(
                'tasks.view_all',
            );

        /*
         * Team managers receive only workload/member data in their permitted
         * scope. Presence and company-wide department analytics are reserved
         * for accounts with tasks.view_all.
         */
        return response()->json([
            'members' => app(TaskTeamDirectory::class)->teamRows(
                $request,
            ),

            'departments' => $canViewAll
                ? app(TaskTeamDirectory::class)->departmentRows(
                    $request,
                )
                : [],

            'active_members' => $canViewAll
                ? app(TaskTeamDirectory::class)->activeMembers(
                    $request,
                )
                : [],
        ]);
    }

    /**
     * Create a top-level team or a child team inside the permitted hierarchy.
     */
    public function storeTeam(
        Request $request,
    ): JsonResponse {
        $tenant =
            app(
                TenantContext::class,
            );

        $data =
            $request->validate([
                'name' => [
                    'required',
                    'string',
                    'max:160',

                    Rule::unique(
                        'task_teams',
                        'name',
                    )
                        ->where(
                            'organization_id',
                            $tenant->id(),
                        )
                        ->where(
                            'department_id',
                            $request->integer(
                                'department_id',
                            ),
                        )
                        ->whereNull(
                            'deleted_at',
                        ),
                ],

                'description' => [
                    'nullable',
                    'string',
                    'max:3000',
                ],

                'department_id' => [
                    'required',
                    'integer',

                    Rule::exists(
                        'departments',
                        'id',
                    )->where(
                        'organization_id',
                        $tenant->id(),
                    ),
                ],

                'parent_team_id' => [
                    'nullable',
                    'integer',

                    Rule::exists(
                        'task_teams',
                        'id',
                    )
                        ->where(
                            'organization_id',
                            $tenant->id(),
                        )
                        ->whereNull(
                            'deleted_at',
                        ),
                ],

                'leader_id' => [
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

                'capacity' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:100',
                ],

                'priority' => [
                    'required',

                    Rule::in([
                        'low',
                        'medium',
                        'high',
                    ]),
                ],

                'member_ids' => [
                    'required',
                    'array',
                    'min:1',
                    'max:100',
                ],

                'member_ids.*' => [
                    'integer',
                    'distinct',

                    Rule::exists(
                        'staff_members',
                        'id',
                    )->where(
                        'organization_id',
                        $tenant->id(),
                    ),
                ],

                'project_ids' => [
                    'sometimes',
                    'array',
                    'max:100',
                ],

                'project_ids.*' => [
                    'integer',
                    'distinct',

                    Rule::exists(
                        'task_projects',
                        'id',
                    )->where(
                        'organization_id',
                        $tenant->id(),
                    ),
                ],
            ]);

        $departmentId =
            (int) $data['department_id'];

        $parent =
            isset(
                $data['parent_team_id'],
            )
                ? TaskTeam::findOrFail(
                    (int) $data['parent_team_id'],
                )
                : null;

        if ($parent) {
            abort_unless(
                TaskAccess::allowed(
                    'teams.subteams.create',
                    $request->user(),
                ),
                403,
            );

            app(TaskTeamDirectory::class)->authorizeTeamAction(
                $parent,
                'teams.subteams.create',
                $request,
            );

            abort_unless(
                (int) $parent->department_id ===
                    $departmentId,
                422,
                'A sub-team must belong to the same department as its parent team.',
            );
        } else {
            abort_unless(
                TaskAccess::allowed(
                    'teams.create',
                    $request->user(),
                ),
                403,
            );

            app(TaskTeamDirectory::class)->authorizeTeamDepartment(
                $departmentId,
                $request,
            );
        }

        $memberIds =
            collect(
                $data['member_ids'],
            )
                ->map(
                    fn ($id): int => (int) $id,
                )
                ->unique()
                ->values();

        abort_unless(
            $memberIds->contains(
                (int) $data['leader_id'],
            ),
            422,
            'Team lead must be one of the selected team members.',
        );

        abort_if(
            $memberIds->count() >
                (int) $data['capacity'],
            422,
            'Team capacity cannot be lower than the number of selected members.',
        );

        $validMembers =
            StaffMember::query()
                ->where(
                    'active',
                    true,
                )
                ->where(
                    'department_id',
                    $departmentId,
                )
                ->whereIn(
                    'id',
                    $memberIds,
                )
                ->count();

        abort_unless(
            $validMembers ===
                $memberIds->count(),
            422,
            'All team members must be active employees in the selected department.',
        );

        $projectIds =
            collect(
                $data['project_ids']
                    ?? [],
            )
                ->map(
                    fn ($id): int => (int) $id,
                )
                ->unique()
                ->values();

        $team =
            DB::transaction(
                function () use (
                    $request,
                    $tenant,
                    $data,
                    $departmentId,
                    $memberIds,
                    $projectIds,
                    $parent,
                ): TaskTeam {
                    $team =
                        TaskTeam::create([
                            'department_id' => $departmentId,

                            'parent_task_team_id' => $parent?->id,

                            'leader_staff_member_id' => (int) $data['leader_id'],

                            'created_by' => $request
                                ->user()
                                ->id,

                            'name' => trim(
                                $data['name'],
                            ),

                            'description' => $data['description']
                                ?? null,

                            'capacity' => (int) $data['capacity'],

                            'priority' => $data['priority'],
                        ]);

                    $team
                        ->members()
                        ->sync(
                            $memberIds
                                ->mapWithKeys(
                                    fn (int $id): array => [
                                        $id => [
                                            'organization_id' => $tenant->id(),
                                        ],
                                    ],
                                )
                                ->all(),
                        );

                    $team
                        ->projects()
                        ->sync(
                            $projectIds
                                ->mapWithKeys(
                                    fn (int $id): array => [
                                        $id => [
                                            'organization_id' => $tenant->id(),
                                        ],
                                    ],
                                )
                                ->all(),
                        );

                    return $team;
                },
                3,
            );

        return response()->json([
            'team' => app(TaskTeamDirectory::class)->serializeTeam(
                app(TaskTeamDirectory::class)->freshTeam(
                    $team,
                ),
            ),
        ], 201);
    }

    /**
     * Return department summary cards and performance totals.
     */
    public function departmentsSummary(
        Request $request,
    ): JsonResponse {
        abort_unless(
            TaskAccess::canViewTeam()
                && TaskAccess::allowed(
                    'tasks.view_all',
                ),
            403,
        );

        return response()->json([
            'departments' => app(TaskTeamDirectory::class)->departmentRows(
                $request,
            ),
        ]);
    }
}
