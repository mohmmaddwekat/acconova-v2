<?php

namespace App\Services\Staff\Screens;

use App\Http\Controllers\Staff\StaffController;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Support\InventoryQuantity as Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Salary accrual and payment recording.
 */
class StaffPayrollScreen
{
    /**
     * Approve missing complete monthly salary periods.
     */
    public function accrue(
        Request $request,
        string $staff,
    ): JsonResponse {
        $data =
            $request->validate([
                'through' => [
                    'required',
                    'date_format:Y-m',
                ],
            ]);

        $through =
            CarbonImmutable::createFromFormat(
                '!Y-m',
                $data['through'],
            );

        abort_unless(
            $through->lt(
                today()->startOfMonth(),
            ),
            422,
        );

        $count =
            DB::transaction(
                function () use (
                    $request,
                    $staff,
                    $through,
                ): int {
                    $member =
                        StaffMember::lockForUpdate()
                            ->findOrFail(
                                $staff,
                            );

                    abort_unless(
                        StaffController::canPay(
                            $member,
                        ),
                        403,
                    );

                    abort_unless(
                        $member->basis ===
                            'month'
                        && $member->active,
                        409,
                    );

                    $history =
                        StaffEntry::where(
                            'staff_member_id',
                            $member->id,
                        )
                            ->where(
                                'kind',
                                'terms',
                            )
                            ->orderBy(
                                'occurred_on',
                            )
                            ->orderBy(
                                'id',
                            )
                            ->get();

                    $initial =
                        $history->first()?->terms['before']
                        ?? $member->toArray();

                    $started =
                        CarbonImmutable::parse(
                            $initial['started_on'],
                        );

                    $start =
                        $started->day ===
                            1
                            ? $started->startOfMonth()
                            : $started
                                ->startOfMonth()
                                ->addMonth();

                    abort_if(
                        $start->diffInMonths(
                            $through,
                            false,
                        ) >
                            600,
                        422,
                    );

                    $existing =
                        StaffEntry::where(
                            'staff_member_id',
                            $member->id,
                        )
                            ->whereIn(
                                'kind',
                                [
                                    'work',
                                    'monthly_allowance',
                                ],
                            )
                            ->get([
                                'kind',
                                'occurred_on',
                            ])
                            ->mapWithKeys(
                                fn (
                                    StaffEntry $entry,
                                ): array => [
                                    $entry->kind
                                    .':'
                                    .substr(
                                        (string) $entry->occurred_on,
                                        0,
                                        7,
                                    ) => true,
                                ],
                            )
                            ->all();

                    $count =
                        0;

                    for (
                        $month =
                            $start;
                        $month->lte(
                            $through,
                        );
                        $month =
                            $month->addMonth()
                    ) {
                        $terms =
                            $initial;

                        foreach (
                            $history as $change
                        ) {
                            if (
                                substr(
                                    (string) $change->occurred_on,
                                    0,
                                    10,
                                ) <=
                                $month->toDateString()
                            ) {
                                $terms =
                                    $change->terms['after'];
                            }
                        }

                        if (
                            (
                                $terms['basis']
                                ?? null
                            ) !==
                                'month'
                            || ! (
                                $terms['active']
                                ?? true
                            )
                        ) {
                            continue;
                        }

                        foreach (
                            [
                                'work' => 'rate',

                                'monthly_allowance' => 'monthly_allowance',
                            ] as $kind => $field
                        ) {
                            if (
                                isset(
                                    $existing[
                                        $kind
                                        .':'
                                        .$month->format(
                                            'Y-m',
                                        )
                                    ],
                                )
                            ) {
                                continue;
                            }

                            $amount =
                                Decimal::toUnits(
                                    $terms[$field]
                                    ?? '0',
                                );

                            if (
                                $amount <=
                                0
                            ) {
                                continue;
                            }

                            StaffEntry::create([
                                'staff_member_id' => $member->id,

                                'created_by' => $request
                                    ->user()
                                    ->id,

                                'request_id' => (string) Str::uuid(),

                                'kind' => $kind,

                                'occurred_on' => $month->toDateString(),

                                'quantity' => $kind ===
                                        'work'
                                        ? '1'
                                        : null,

                                'rate' => $kind ===
                                        'work'
                                        ? $terms['rate']
                                        : null,

                                'amount' => Decimal::fromUnits(
                                    $amount,
                                ),

                                'notes' => 'Monthly accrual '
                                    .$month->format(
                                        'Y-m',
                                    ),

                                'terms' => [
                                    'basis' => 'month',

                                    'currency' => $member->currency,

                                    'accrual' => true,
                                ],
                            ]);

                            $count++;
                        }
                    }

                    return $count;
                },
            );

        return response()->json([
            'created' => $count,
        ]);
    }

    /**
     * Record one payroll ledger operation.
     */
    public function record(
        Request $request,
        string $staff,
    ): JsonResponse {
        $data =
            $request->validate([
                'request_id' => [
                    'required',
                    'uuid',
                ],

                'kind' => [
                    'required',

                    Rule::in([
                        'work',
                        'bonus',
                        'allowance',
                        'monthly_allowance',
                        'deduction',
                        'payment',
                        'advance',
                    ]),
                ],

                'occurred_on' => [
                    'required',
                    'date_format:Y-m-d',
                    'before_or_equal:today',
                ],

                'quantity' => [
                    'required_if:kind,work',
                    'nullable',
                    'numeric',
                    'gt:0',
                    'max:9999',
                    'regex:/^\d+(\.\d{1,4})?$/',
                ],

                'amount' => [
                    'required_unless:kind,work,monthly_allowance',
                    'nullable',
                    'numeric',
                    'gt:0',
                    'max:999999999',
                    'regex:/^\d+(\.\d{1,4})?$/',
                ],

                'notes' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],
            ]);

        $entry =
            DB::transaction(
                function () use (
                    $request,
                    $staff,
                    $data,
                ): StaffEntry {
                    $member =
                        StaffMember::lockForUpdate()
                            ->findOrFail(
                                $staff,
                            );

                    abort_unless(
                        StaffController::canPay(
                            $member,
                        ),
                        403,
                    );

                    abort_if(
                        ! $member->active
                        && in_array(
                            $data['kind'],
                            [
                                'work',
                                'monthly_allowance',
                            ],
                            true,
                        ),
                        409,
                    );

                    abort_if(
                        StaffEntry::where(
                            'request_id',
                            $data['request_id'],
                        )->exists(),
                        409,
                    );

                    if (
                        $data['kind'] ===
                            'monthly_allowance'
                        || (
                            $data['kind'] ===
                                'work'
                            && $member->basis ===
                                'month'
                        )
                    ) {
                        abort_unless(
                            substr(
                                $data['occurred_on'],
                                8,
                                2,
                            ) ===
                                '01',
                            422,
                        );

                        abort_if(
                            StaffEntry::where(
                                'staff_member_id',
                                $member->id,
                            )
                                ->where(
                                    'kind',
                                    $data['kind'],
                                )
                                ->whereDate(
                                    'occurred_on',
                                    $data['occurred_on'],
                                )
                                ->exists(),
                            409,
                        );

                        if (
                            $data['kind'] ===
                            'work'
                        ) {
                            abort_unless(
                                Decimal::toUnits(
                                    $data['quantity'],
                                ) ===
                                    10000,
                                422,
                            );
                        }
                    }

                    if (
                        $data['kind'] ===
                            'work'
                        && $member->basis !==
                            'month'
                    ) {
                        abort_if(
                            DB::table(
                                'staff_attendances',
                            )
                                ->where(
                                    'staff_member_id',
                                    $member->id,
                                )
                                ->whereDate(
                                    'occurred_on',
                                    $data['occurred_on'],
                                )
                                ->exists(),
                            409,
                        );
                    }

                    $amount =
                        $data['kind'] ===
                            'work'
                            ? intdiv(
                                Decimal::toUnits(
                                    $data['quantity'],
                                )
                                * Decimal::toUnits(
                                    $member->rate,
                                )
                                + 5000,
                                10000,
                            )
                            : (
                                $data['kind'] ===
                                    'monthly_allowance'
                                    ? Decimal::toUnits(
                                        $member->monthly_allowance,
                                    )
                                    : Decimal::toUnits(
                                        $data['amount'],
                                    )
                            );

                    abort_if(
                        $amount <=
                        0,
                        422,
                    );

                    if (
                        in_array(
                            $data['kind'],
                            [
                                'deduction',
                                'payment',
                                'advance',
                            ],
                            true,
                        )
                    ) {
                        $amount =
                            -$amount;
                    }

                    return StaffEntry::create([
                        ...$data,

                        'amount' => Decimal::fromUnits(
                            $amount,
                        ),

                        'quantity' => $data['kind'] ===
                                'work'
                                ? $data['quantity']
                                : null,

                        'rate' => $data['kind'] ===
                                'work'
                                ? $member->rate
                                : null,

                        'staff_member_id' => $member->id,

                        'created_by' => $request
                            ->user()
                            ->id,

                        'terms' => [
                            'basis' => $member->basis,

                            'unit' => $member->unit,

                            'currency' => $member->currency,

                            'monthly_allowance' => $member->monthly_allowance,
                        ],
                    ]);
                },
            );

        return response()->json([
            'data' => $entry,
        ], 201);
    }
}
