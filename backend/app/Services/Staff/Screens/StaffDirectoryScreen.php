<?php

namespace App\Services\Staff\Screens;

use App\Http\Controllers\Staff\StaffController;
use App\Models\Department;
use App\Models\Membership;
use App\Models\StaffMember;
use App\Models\WorkspaceRole;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff list with filters, sorting and pagination.
 */
class StaffDirectoryScreen
{
    /**
     * Order the directory by the column chosen in the table header; names
     * stay the tie breaker and the default order.
     *
     * @param  Builder<StaffMember>  $query
     * @return Builder<StaffMember>
     */
    public static function applyIndexSort(
        $query,
        ?string $sort,
        string $direction,
    ) {
        match ($sort) {
            'department' => $query->orderByRaw(
                '(select departments.name from departments where departments.id = staff_members.department_id) '.$direction,
            ),
            'contact' => $query->orderBy('phone', $direction),
            'basis' => $query->orderBy('basis', $direction),
            'balance' => $query->orderBy('balance', $direction),
            'status' => $query->orderBy('active', $direction),
            default => $query->orderBy('name', $sort === 'name' ? $direction : 'asc'),
        };

        return $sort !== null && $sort !== 'name'
            ? $query->orderBy('name')
            : $query;
    }

    /**
     * Return Staff records visible to the current permission scope.
     */
    public function index(
        Request $request,
    ): JsonResponse {
        $query =
            StaffMember::query();

        if (
            ! StaffController::allowed(
                'staff.view',
            )
        ) {
            $query->where(
                function (
                    $query,
                ) use (
                    $request,
                ): void {
                    $query->where(
                        'user_id',
                        $request
                            ->user()
                            ->id,
                    );

                    if (
                        StaffController::hasTeamScope()
                    ) {
                        $query->orWhereIn(
                            'department_id',
                            StaffController::managedDepartmentIds(),
                        );
                    }
                },
            );
        }

        $filters =
            $request->validate([
                'include_accounts' => [
                    'sometimes',
                    'boolean',
                ],

                'search' => [
                    'nullable',
                    'string',
                    'max:100',
                ],

                'department_id' => [
                    'nullable',
                    'integer',
                ],

                'basis' => [
                    'nullable',

                    Rule::in([
                        'hour',
                        'day',
                        'month',
                        'piece',
                    ]),
                ],

                'active' => [
                    'nullable',

                    Rule::in([
                        '0',
                        '1',
                    ]),
                ],

                'per_page' => [
                    'nullable',
                    'integer',
                    'min:20',
                    'max:100',
                ],

                'sort' => [
                    'nullable',
                    Rule::in([
                        'name',
                        'department',
                        'contact',
                        'basis',
                        'balance',
                        'status',
                    ]),
                ],

                'sort_direction' => [
                    'nullable',
                    Rule::in(['asc', 'desc']),
                ],
            ]);

        if (
            ! empty(
                $filters['search']
            )
        ) {
            $query->where(
                function (
                    $query,
                ) use (
                    $filters,
                ): void {
                    $search =
                        '%'
                        .$filters['search']
                        .'%';

                    $query
                        ->where(
                            'name',
                            'like',
                            $search,
                        )
                        ->orWhere(
                            'job_title',
                            'like',
                            $search,
                        )
                        ->orWhere(
                            'phone',
                            'like',
                            $search,
                        );
                },
            );
        }

        foreach (
            [
                'department_id',
                'basis',
                'active',
            ] as $filter
        ) {
            if (
                isset(
                    $filters[$filter],
                )
                && $filters[$filter] !==
                    ''
            ) {
                $query->where(
                    $filter,
                    $filters[$filter],
                );
            }
        }

        $query->withSum(
            [
                'entries as balance' => fn ($query) => $query->where(
                    'kind',
                    '!=',
                    'terms',
                ),
            ],
            'amount',
        );

        return response()->json([
            'data' => $this->applyIndexSort(
                $query,
                $filters['sort'] ?? null,
                ($filters['sort_direction'] ?? 'asc') === 'desc'
                    ? 'desc'
                    : 'asc',
            )
                ->paginate(
                    (int) (
                        $filters['per_page']
                        ?? 50
                    ),
                ),

            'can_invite' => app(
                TenantContext::class,
            )->role()->value ===
                    'owner',

            'can_view' => StaffController::allowed(
                'staff.view',
            )
                || StaffController::hasTeamScope(),

            'can_manage' => StaffController::allowed(
                'staff.manage',
            )
                || StaffController::allowed(
                    'staff.team_manage',
                ),

            'can_attendance' => StaffController::allowed(
                'staff.attendance',
            )
                || StaffController::allowed(
                    'staff.team_attendance',
                ),

            'can_pay' => StaffController::allowed(
                'staff.pay',
            )
                || StaffController::allowed(
                    'staff.team_pay',
                ),

            'can_import' => StaffController::allowed(
                'staff.import',
            ),

            'currency' => app(
                TenantContext::class,
            )->organization()->preferences['currency']
                ?? 'ILS',

            'roles' => app(
                TenantContext::class,
            )->role()->value ===
                    'owner'
                    ? WorkspaceRole::orderBy(
                        'name',
                    )->get([
                        'id',
                        'name',
                    ])
                    : [],

            'departments' => Department::orderBy(
                'name',
            )->get([
                'id',
                'name',
                'manager_id',
            ]),

            'accounts' => (
                StaffController::allowed(
                    'staff.manage',
                )
                || StaffController::allowed(
                    'staff.team_manage',
                )
            )
                && $request->boolean(
                    'include_accounts',
                )
                    ? Membership::with(
                        'user:id,name,email',
                    )
                        ->get()
                        ->map(
                            fn (
                                Membership $member,
                            ): array => [
                                'id' => $member->user_id,

                                'name' => $member->user->name,

                                'email' => $member->user->email,
                            ],
                        )
                    : [],
        ]);
    }
}
