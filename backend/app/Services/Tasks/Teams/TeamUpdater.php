<?php

namespace App\Services\Tasks\Teams;

use App\Models\StaffMember;
use App\Models\Task;
use App\Models\TaskTeam;
use App\Services\Tasks\TaskTeamDirectory;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Updates a task team, its members and settings.
 */
class TeamUpdater
{
    /**
     * Update team details, hierarchy, members, lead, or linked projects.
     */
    public function updateTeam(
        Request $request,
        string $team,
    ): JsonResponse {
        $item =
            TaskTeam::query()
                ->with([
                    'members:id',
                    'projects:id',
                ])
                ->findOrFail(
                    $team,
                );

        $tenant =
            app(
                TenantContext::class,
            );

        $data =
            $request->validate([
                'name' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:160',

                    Rule::unique(
                        'task_teams',
                        'name',
                    )
                        ->ignore(
                            $item->id,
                        )
                        ->where(
                            'organization_id',
                            $tenant->id(),
                        )
                        ->where(
                            'department_id',
                            $item->department_id,
                        )
                        ->whereNull(
                            'deleted_at',
                        ),
                ],

                'description' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:3000',
                ],

                'parent_team_id' => [
                    'sometimes',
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
                    'sometimes',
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
                    'sometimes',
                    'required',
                    'integer',
                    'min:1',
                    'max:100',
                ],

                'priority' => [
                    'sometimes',
                    'required',

                    Rule::in([
                        'low',
                        'medium',
                        'high',
                    ]),
                ],

                'member_ids' => [
                    'sometimes',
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

        $detailFields =
            array_intersect(
                array_keys(
                    $data,
                ),
                [
                    'name',
                    'description',
                    'capacity',
                    'priority',
                ],
            );

        if ($detailFields !== []) {
            app(TaskTeamDirectory::class)->authorizeTeamAction(
                $item,
                'teams.update',
                $request,
            );
        }

        if (
            array_key_exists(
                'leader_id',
                $data,
            )
        ) {
            app(TaskTeamDirectory::class)->authorizeTeamAction(
                $item,
                'teams.lead.manage',
                $request,
            );
        }

        if (
            array_key_exists(
                'member_ids',
                $data,
            )
        ) {
            app(TaskTeamDirectory::class)->authorizeTeamAction(
                $item,
                'teams.members.manage',
                $request,
            );
        }

        if (
            array_key_exists(
                'project_ids',
                $data,
            )
        ) {
            app(TaskTeamDirectory::class)->authorizeTeamAction(
                $item,
                'teams.projects.manage',
                $request,
            );
        }

        $parentId =
            $item->parent_task_team_id !== null
                ? (int) $item->parent_task_team_id
                : null;

        if (
            array_key_exists(
                'parent_team_id',
                $data,
            )
        ) {
            app(TaskTeamDirectory::class)->authorizeTeamAction(
                $item,
                'teams.move',
                $request,
            );

            $parentId =
                $data['parent_team_id'] !== null
                    ? (int) $data['parent_team_id']
                    : null;

            abort_if(
                $parentId ===
                    (int) $item->id,
                422,
                'A team cannot be its own parent.',
            );

            if ($parentId !== null) {
                $parent =
                    TaskTeam::findOrFail(
                        $parentId,
                    );

                app(TaskTeamDirectory::class)->authorizeTeamAction(
                    $parent,
                    'teams.view',
                    $request,
                );

                abort_unless(
                    (int) $parent->department_id ===
                        (int) $item->department_id,
                    422,
                    'A team can only move below a team in the same department.',
                );

                abort_if(
                    in_array(
                        $parentId,
                        app(TaskTeamDirectory::class)->teamDescendantIds(
                            $item->id,
                        ),
                        true,
                    ),
                    422,
                    'A team cannot be moved below one of its descendants.',
                );
            } else {
                app(TaskTeamDirectory::class)->authorizeTeamDepartment(
                    (int) $item->department_id,
                    $request,
                );
            }
        }

        $memberIds =
            collect(
                array_key_exists(
                    'member_ids',
                    $data,
                )
                    ? $data['member_ids']
                    : $item
                        ->members
                        ->pluck(
                            'id',
                        )
                        ->all(),
            )
                ->map(
                    fn ($id): int => (int) $id,
                )
                ->unique()
                ->values();

        $leaderId =
            array_key_exists(
                'leader_id',
                $data,
            )
                ? (int) $data['leader_id']
                : (int) $item->leader_staff_member_id;

        $capacity =
            array_key_exists(
                'capacity',
                $data,
            )
                ? (int) $data['capacity']
                : (int) $item->capacity;

        abort_unless(
            $leaderId > 0
            && $memberIds->contains(
                $leaderId,
            ),
            422,
            'The team lead must remain a member of the team.',
        );

        abort_if(
            $memberIds->count() >
                $capacity,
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
                    $item->department_id,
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
            'All team members must be active employees in the team department.',
        );

        $projectIds =
            collect(
                array_key_exists(
                    'project_ids',
                    $data,
                )
                    ? $data['project_ids']
                    : $item
                        ->projects
                        ->pluck(
                            'id',
                        )
                        ->all(),
            )
                ->map(
                    fn ($id): int => (int) $id,
                )
                ->unique()
                ->values();

        DB::transaction(
            function () use (
                $item,
                $data,
                $tenant,
                $leaderId,
                $capacity,
                $memberIds,
                $projectIds,
                $parentId,
            ): void {
                $payload = [];

                foreach (
                    [
                        'name',
                        'description',
                        'priority',
                    ] as $field
                ) {
                    if (
                        array_key_exists(
                            $field,
                            $data,
                        )
                    ) {
                        $payload[$field] =
                            $field ===
                                'name'
                                ? trim(
                                    $data[$field],
                                )
                                : $data[$field];
                    }
                }

                if (
                    array_key_exists(
                        'parent_team_id',
                        $data,
                    )
                ) {
                    $payload['parent_task_team_id'] =
                        $parentId;
                }

                if (
                    array_key_exists(
                        'leader_id',
                        $data,
                    )
                ) {
                    $payload['leader_staff_member_id'] =
                        $leaderId;
                }

                if (
                    array_key_exists(
                        'capacity',
                        $data,
                    )
                ) {
                    $payload['capacity'] =
                        $capacity;
                }

                if ($payload !== []) {
                    $item->update(
                        $payload,
                    );
                }

                if (
                    array_key_exists(
                        'member_ids',
                        $data,
                    )
                    || array_key_exists(
                        'leader_id',
                        $data,
                    )
                ) {
                    $item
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
                }

                if (
                    array_key_exists(
                        'project_ids',
                        $data,
                    )
                ) {
                    $item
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
                }
            },
            3,
        );

        return response()->json([
            'team' => app(TaskTeamDirectory::class)->serializeTeam(
                app(TaskTeamDirectory::class)->freshTeam(
                    $item,
                ),
            ),
        ]);
    }
}
