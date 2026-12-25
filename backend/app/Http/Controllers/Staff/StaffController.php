<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\CreateStaffMember;
use App\Actions\Staff\UpdateStaffMember;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SaveStaffMemberRequest;
use App\Models\Department;
use App\Models\Membership;
use App\Models\StaffMember;
use App\Models\WorkspaceRole;
use App\Services\Staff\Screens\StaffDirectoryScreen;
use App\Services\Staff\Screens\StaffOverviewScreen;
use App\Services\Staff\Screens\StaffPayrollScreen;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    /**
     * Determine whether the current workspace member owns one permission.
     */
    public static function allowed(
        string $permission,
    ): bool {
        if (
            in_array(
                app(
                    TenantContext::class,
                )->role()->value,
                [
                    'owner',
                    'admin',
                ],
                true,
            )
        ) {
            return true;
        }

        $membership =
            Membership::where(
                'user_id',
                auth()->id(),
            )->first();

        $role =
            $membership?->workspace_role_id
                ? WorkspaceRole::find(
                    $membership->workspace_role_id,
                )
                : null;

        return $role
            && $role->base_role ===
                $membership->role->value
            && in_array(
                $permission,
                $role->permissions,
                true,
            );
    }

    /**
     * Return whether the member has any permission scoped to managed teams.
     */
    public static function hasTeamScope(): bool
    {
        foreach (
            [
                'staff.team_view',
                'staff.team_manage',
                'staff.team_attendance',
                'staff.team_pay',
            ] as $permission
        ) {
            if (
                self::allowed(
                    $permission,
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return department IDs managed by the current user's linked Staff record.
     *
     * @return list<int>
     */
    public static function managedDepartmentIds(): array
    {
        return Department::whereIn(
            'manager_id',
            StaffMember::where(
                'user_id',
                auth()->id(),
            )
                ->where(
                    'active',
                    true,
                )
                ->select(
                    'id',
                ),
        )
            ->pluck(
                'id',
            )
            ->map(
                fn ($id): int => (int) $id,
            )
            ->all();
    }

    /**
     * Determine whether the current user may see one Staff record.
     */
    public static function canView(
        StaffMember $member,
    ): bool {
        if (
            self::allowed(
                'staff.view',
            )
        ) {
            return true;
        }

        if (
            (int) $member->user_id ===
            (int) auth()->id()
        ) {
            return true;
        }

        return self::hasTeamScope()
            && in_array(
                (int) $member->department_id,
                self::managedDepartmentIds(),
                true,
            );
    }

    /**
     * Determine whether the current user may change one Staff profile.
     */
    public static function canManage(
        StaffMember $member,
    ): bool {
        if (
            self::allowed(
                'staff.manage',
            )
        ) {
            return true;
        }

        return self::allowed(
            'staff.team_manage',
        )
            && in_array(
                (int) $member->department_id,
                self::managedDepartmentIds(),
                true,
            );
    }

    /**
     * Determine whether the current user may record attendance for one person.
     */
    public static function canRecordAttendance(
        StaffMember $member,
    ): bool {
        if (
            self::allowed(
                'staff.attendance',
            )
        ) {
            return true;
        }

        return self::allowed(
            'staff.team_attendance',
        )
            && in_array(
                (int) $member->department_id,
                self::managedDepartmentIds(),
                true,
            );
    }

    /**
     * Determine whether the current user may mutate payroll for one person.
     */
    public static function canPay(
        StaffMember $member,
    ): bool {
        return self::allowed(
            'staff.pay',
        )
        || (
            self::allowed(
                'staff.team_pay',
            )
            && in_array(
                (int) $member->department_id,
                self::managedDepartmentIds(),
                true,
            )
        );
    }

    /**
     * Return Staff records visible to the current permission scope.
     */
    public function index(
        Request $request,
    ): JsonResponse {
        return app(StaffDirectoryScreen::class)->index($request);
    }

    /**
     * Return the organization-scoped people overview used by the dedicated
     * employee dashboard, attendance, payroll and insights pages.
     */
    public function overview(
        Request $request,
    ): JsonResponse {
        return app(StaffOverviewScreen::class)->overview($request);
    }

    /**
     * Create a Staff member in the permitted company/team scope.
     */
    public function store(SaveStaffMemberRequest $request, CreateStaffMember $create): JsonResponse
    {
        return response()->json(['data' => $create->execute($request->profile())], 201);
    }

    /**
     * Update a Staff profile only inside the permitted management scope.
     */
    public function update(SaveStaffMemberRequest $request, string $staff, UpdateStaffMember $update): JsonResponse
    {
        return response()->json(['data' => $update->execute($staff, $request->profile(), (int) $request->user()->id)]);
    }

    /**
     * Return one employee ledger inside the allowed visibility scope.
     */
    public function ledger(
        Request $request,
        string $staff,
    ): JsonResponse {
        return app(StaffOverviewScreen::class)->ledger($request, $staff);
    }

    /**
     * Approve missing complete monthly salary periods.
     */
    public function accrue(
        Request $request,
        string $staff,
    ): JsonResponse {
        return app(StaffPayrollScreen::class)->accrue($request, $staff);
    }

    /**
     * Record one payroll ledger operation.
     */
    public function record(
        Request $request,
        string $staff,
    ): JsonResponse {
        return app(StaffPayrollScreen::class)->record($request, $staff);
    }
}
