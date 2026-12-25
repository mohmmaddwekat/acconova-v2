<?php

namespace App\Services\Account;

use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Employment, role title and active session details shown on the profile page.
 */
class ProfileEmployment
{
    /**
     * Read the authenticated user's employee record inside the active workspace.
     *
     * Only staff_members.user_id is used to identify an employee account. The
     * system deliberately never links records by name because two employees may
     * legally have identical names.
     *
     * @return array<string, mixed>|null
     */
    public function employmentForCurrentWorkspace(
        Request $request,
    ): ?array {
        $organizationId =
            $request
                ->session()
                ->get(
                    OrganizationAccess::SESSION_KEY,
                );

        if (
            ! is_numeric(
                $organizationId,
            )
            || (int) $organizationId <=
                0
        ) {
            return null;
        }

        $organizationId =
            (int) $organizationId;

        $membership =
            $request
                ->user()
                ->memberships()
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->first();

        if (
            ! $membership
        ) {
            return null;
        }

        $staff =
            DB::table(
                'staff_members as staff',
            )
                ->leftJoin(
                    'departments as department',
                    function (
                        $join,
                    ) use (
                        $organizationId,
                    ): void {
                        $join
                            ->on(
                                'department.id',
                                '=',
                                'staff.department_id',
                            )
                            ->where(
                                'department.organization_id',
                                '=',
                                $organizationId,
                            );
                    },
                )
                ->leftJoin(
                    'staff_members as manager',
                    function (
                        $join,
                    ) use (
                        $organizationId,
                    ): void {
                        $join
                            ->on(
                                'manager.id',
                                '=',
                                'department.manager_id',
                            )
                            ->where(
                                'manager.organization_id',
                                '=',
                                $organizationId,
                            )
                            ->whereNull(
                                'manager.deleted_at',
                            );
                    },
                )
                ->where(
                    'staff.organization_id',
                    $organizationId,
                )
                ->where(
                    'staff.user_id',
                    $request
                        ->user()
                        ->id,
                )
                ->whereNull(
                    'staff.deleted_at',
                )
                ->first([
                    'staff.id',
                    'staff.name',
                    'staff.job_title',
                    'staff.phone',
                    'staff.basis',
                    'staff.unit',
                    'staff.currency',
                    'staff.started_on',
                    'staff.active',
                    'staff.department_id',

                    'department.name as department_name',

                    'manager.id as manager_id',
                    'manager.name as manager_name',
                ]);

        $organization =
            DB::table(
                'organizations',
            )
                ->where(
                    'id',
                    $organizationId,
                )
                ->first([
                    'id',
                    'name',
                ]);

        $workspaceRole =
            $membership->workspace_role_id
                ? DB::table(
                    'workspace_roles',
                )
                    ->where(
                        'id',
                        $membership->workspace_role_id,
                    )
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->first([
                        'id',
                        'name',
                    ])
                : null;

        return [
            'linked' => $staff !==
                null,

            'organization' => [
                'id' => $organizationId,

                'name' => $organization?->name,
            ],

            'membership_role' => $membership
                ->role
                ->value,

            'workspace_role' => $workspaceRole
                    ? [
                        'id' => (int) $workspaceRole->id,

                        'name' => $workspaceRole->name,
                    ]
                    : null,

            'staff_member_id' => $staff
                    ? (int) $staff->id
                    : null,

            'name' => $staff?->name,

            'job_title' => $staff?->job_title,

            'phone' => $staff?->phone,

            'department' => $staff?->department_id
                    ? [
                        'id' => (int) $staff->department_id,

                        'name' => $staff->department_name,
                    ]
                    : null,

            'manager' => $staff?->manager_id
                    ? [
                        'id' => (int) $staff->manager_id,

                        'name' => $staff->manager_name,
                    ]
                    : null,

            'started_on' => $staff?->started_on,

            'active' => $staff
                    ? (bool) $staff->active
                    : null,

            'basis' => $staff?->basis,

            'unit' => $staff?->unit,

            'currency' => $staff?->currency,
        ];
    }

    /**
     * Return the authenticated account merged with its workspace employment
     * identity, as shown on the profile page.
     *
     * Company-managed phone and job title fill gaps the personal account left
     * empty. The display title is display-only and never persisted.
     *
     * @return array<string, mixed>
     */
    public function profileFor(
        Request $request,
    ): array {
        $user = $request->user();
        $employment = $this->employmentForCurrentWorkspace($request);

        $userData = $user->only([
            'id',
            'name',
            'email',
            'phone',
            'job_title',
            'bio',
            'pending_email',
            'email_verified_at',
            'created_at',
            'show_email',
            'show_phone',
        ]);

        foreach (['phone', 'job_title'] as $field) {
            if (empty($userData[$field]) && ! empty($employment[$field])) {
                $userData[$field] = $employment[$field];
            }
        }

        return [
            'user' => $userData,
            'display_job_title' => $userData['job_title']
                ?: $this->roleDisplayTitle($employment['membership_role'] ?? null),
            'avatar_path' => $user->avatar_path,
            'avatar_version' => $user->updated_at->timestamp,
            'employment' => $employment,
            'sessions' => $this->sessionsFor($request),
        ];
    }

    /**
     * Return a human-readable display fallback for memberships that do not yet
     * have an explicit professional job title.
     */
    public function roleDisplayTitle(
        ?string $role,
    ): ?string {
        return match (
            $role
        ) {
            'owner' => 'Business Owner',

            'admin' => 'Administrator',

            'manager' => 'Manager',

            'accountant' => 'Accountant',

            'employee' => 'Employee',

            default => null,
        };
    }

    /**
     * Return browser sessions when Laravel uses database-backed sessions.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sessionsFor(
        Request $request,
    ): array {
        if (
            config(
                'session.driver',
            ) !==
                'database'
        ) {
            return [];
        }

        return DB::connection(
            config(
                'session.connection',
            ),
        )
            ->table(
                config(
                    'session.table',
                    'sessions',
                ),
            )
            ->where(
                'user_id',
                $request
                    ->user()
                    ->id,
            )
            ->orderByDesc(
                'last_activity',
            )
            ->get([
                'id',
                'ip_address',
                'user_agent',
                'last_activity',
            ])
            ->map(
                fn (
                    object $row,
                ): array => [
                    'id' => $row->id,

                    'ip' => $row->ip_address,

                    'agent' => $row->user_agent,

                    'last_activity' => $row->last_activity,

                    'current' => $row->id ===
                        $request
                            ->session()
                            ->getId(),
                ],
            )
            ->values()
            ->all();
    }
}
