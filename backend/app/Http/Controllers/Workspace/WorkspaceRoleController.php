<?php

namespace App\Http\Controllers\Workspace;

use App\Actions\Workspace\AssignWorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\AssignWorkspaceRoleRequest;
use App\Http\Requests\Workspace\PreviewRoleAssignmentRequest;
use App\Http\Requests\Workspace\SaveWorkspaceRoleRequest;
use App\Models\Membership;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Services\Workspace\WorkspacePermissions;
use App\Services\Workspace\WorkspaceRoleCatalog;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

class WorkspaceRoleController extends Controller
{
    /**
     * Only the workspace Owner may create, edit, or assign custom roles.
     */
    private function authorizeOwner(): void
    {
        abort_unless(
            app(
                TenantContext::class,
            )->role()->value ===
                'owner',
            403,
        );
    }

    /**
     * Return workspace roles, members, templates, and available permissions.
     */
    public function index(): JsonResponse
    {
        $this->authorizeOwner();

        $roles = WorkspaceRole::orderBy(
            'name',
        )->get();

        $rolesById = $roles->keyBy(
            'id',
        );

        $presentedRoles = $roles
            ->map(
                function (WorkspaceRole $role): array {
                    $data = $role->toArray();

                    $data['permissions'] =
                        WorkspaceFeaturePermissions::effectiveForRole(
                            $role->base_role,
                            $role->is_custom
                                ? ($role->permissions ?? [])
                                : null,
                        );

                    return $data;
                },
            )
            ->values();

        $members = Membership::with(
            'user:id,name,email',
        )
            ->orderBy(
                'id',
            )
            ->get()
            ->map(
                function (
                    Membership $membership,
                ) use (
                    $rolesById,
                ): array {
                    $baseRole =
                        $membership
                            ->role
                            ->value;

                    $workspaceRole =
                        $membership
                            ->workspace_role_id
                            ? $rolesById->get(
                                $membership
                                    ->workspace_role_id,
                            )
                            : null;

                    $isCustom =
                        $workspaceRole
                        && $workspaceRole
                            ->is_custom;

                    $permissions =
                        WorkspaceFeaturePermissions::effectiveForRole(
                            $baseRole,
                            $isCustom
                                ? (
                                    $workspaceRole
                                        ->permissions
                                    ?? []
                                )
                                : null,
                        );

                    $accessMode =
                        in_array(
                            $baseRole,
                            [
                                'owner',
                                'admin',
                            ],
                            true,
                        )
                            ? 'full'
                            : (
                                $isCustom
                                    ? 'custom'
                                    : 'built_in'
                            );

                    return [
                        'id' => $membership->id,
                        'user_id' => $membership->user_id,
                        'role' => $baseRole,
                        'workspace_role_id' => $membership->workspace_role_id,
                        'user' => [
                            'name' => $membership->user?->name
                                ?? '—',
                            'email' => $membership->user?->email
                                ?? '—',
                        ],
                        'role_name' => $workspaceRole?->name,
                        'access_mode' => $accessMode,
                        'effective_permissions' => array_values(
                            array_intersect(
                                WorkspacePermissions::keys(),
                                $permissions,
                            ),
                        ),
                        'permission_count' => count(
                            array_intersect(
                                WorkspacePermissions::keys(),
                                $permissions,
                            ),
                        ),
                        'full_access' => $accessMode === 'full',
                    ];
                },
            )
            ->values();

        return response()->json([
            'roles' => $presentedRoles,

            'members' => $members,

            'presets' => WorkspaceRoleCatalog::presets(),

            'permission_keys' => WorkspacePermissions::keys(),

            'permission_groups' => array_values(
                WorkspaceFeaturePermissions::groups(),
            ),

            'permission_dependencies' => WorkspaceFeaturePermissions::dependencies(),
        ]);
    }

    /**
     * Create or update one custom role.
     */
    public function store(SaveWorkspaceRoleRequest $request): JsonResponse
    {
        $roleId = $request->route('workspaceRole');

        $data = $request->validated();

        $presetKey =
            $data['preset_key']
            ?? null;

        unset(
            $data['preset_key'],
        );

        if (
            $presetKey
            && $data['permissions'] ===
            []
        ) {
            $preset =
                WorkspaceRoleCatalog::preset(
                    $presetKey,
                );

            if ($preset) {
                $data['permissions'] =
                    $preset['permissions'];
            }
        }

        $data['permissions'] =
            WorkspaceRoleCatalog::normalizePermissions(
                $data['permissions'],
            );

        /*
         * Custom roles are permission-driven. Keeping the underlying legacy role
         * at Employee prevents Manager/Accountant defaults from bypassing the
         * explicit custom permission matrix.
         */
        if (
            $data['is_custom']
            ?? false
        ) {
            $data['base_role'] =
                'employee';
        }

        if ($roleId) {
            $role =
                WorkspaceRole::findOrFail(
                    $roleId,
                );

            $role->update(
                $data,
            );

            Membership::where(
                'workspace_role_id',
                $role->id,
            )
                ->where(
                    'role',
                    '!=',
                    'owner',
                )
                ->update([
                    'role' => $role->base_role,
                ]);

            return response()->json([
                'data' => $role->fresh(),
            ]);
        }

        return response()->json([
            'data' => WorkspaceRole::create(
                $data,
            ),
        ], 201);
    }

    /**
     * Resolve one account before role assignment.
     */
    public function preview(PreviewRoleAssignmentRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user =
            User::where(
                'email',
                strtolower(
                    trim(
                        $data['email'],
                    ),
                ),
            )->firstOrFail();

        return response()->json([
            'id' => $user->id,

            'name' => $user->name,

            'email' => $user->email,
        ]);
    }

    /**
     * Promote or reassign one existing member to a custom workspace role.
     *
     * The current Owner password is required every time because role promotion
     * may grant access to sensitive company, payroll, inventory, or financial
     * information.
     */
    public function assign(AssignWorkspaceRoleRequest $request, AssignWorkspaceRole $assignment): JsonResponse
    {
        $data = $request->validated();

        $role =
            WorkspaceRole::findOrFail(
                $data['workspace_role_id'],
            );

        $user =
            User::where(
                'email',
                strtolower(
                    trim(
                        $data['email'],
                    ),
                ),
            )->firstOrFail();

        abort_if(
            (int) $data['confirmed_user_id'] !==
                $user->id,
            409,
        );

        $assignment->execute($user, $role);

        return response()->json([
            'ok' => true,

            'role' => [
                'id' => $role->id,

                'name' => $role->name,

                'permissions' => $role->permissions,
            ],
        ]);
    }
}
