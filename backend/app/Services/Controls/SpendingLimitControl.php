<?php

namespace App\Services\Controls;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Spending limits: list, create and update.
 */
class SpendingLimitControl
{
    public function spendingLimits(
        int $organizationId,
    ): array {
        $month =
            CarbonImmutable::today()
                ->startOfMonth();

        return DB::table(
            'department_spending_limits as limit',
        )
            ->join(
                'departments as department',
                'department.id',
                '=',
                'limit.department_id',
            )
            ->where(
                'limit.organization_id',
                $organizationId,
            )
            ->orderBy(
                'department.name',
            )
            ->get([
                'limit.*',
                'department.name as department',
            ])
            ->map(
                function ($row) use (
                    $organizationId,
                    $month,
                ): array {
                    $spent =
                        app(ControlInsights::class)->departmentSpend(
                            $organizationId,
                            (int) $row->department_id,
                            (string) $row->currency,
                            $month,
                        );

                    $limit =
                        (float) $row->monthly_limit;

                    return [
                        ...((array) $row),
                        'month' => $month->format(
                            'Y-m',
                        ),
                        'spent' => number_format(
                            $spent,
                            4,
                            '.',
                            '',
                        ),
                        'remaining' => number_format(
                            max(
                                $limit - $spent,
                                0,
                            ),
                            4,
                            '.',
                            '',
                        ),
                        'usage_percent' => $limit > 0
                                ? round(
                                    $spent
                                        / $limit
                                        * 100,
                                    2,
                                )
                                : 0,
                    ];
                },
            )
            ->all();
    }

    public function storeSpendingLimit(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'department_id' => [
                'required',
                'integer',
            ],
            'monthly_limit' => [
                'required',
                'numeric',
                'gt:0',
            ],
            'currency' => [
                'required',
                'regex:/^[A-Z]{3}$/',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        app(ControlRecordGuards::class)->assertTenantRecord(
            'departments',
            (int) $data['department_id'],
            $organizationId,
        );

        DB::table(
            'department_spending_limits',
        )->updateOrInsert([
            'organization_id' => $organizationId,
            'department_id' => (int) $data['department_id'],
            'currency' => strtoupper(
                $data['currency'],
            ),
        ], [
            'monthly_limit' => $data['monthly_limit'],
            'active' => true,
            'notes' => $data['notes']
            ?? null,
            'updated_at' => now(),
            'created_at' => now(),
        ]);

        return DB::table(
            'department_spending_limits',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'department_id',
                (int) $data['department_id'],
            )
            ->where(
                'currency',
                strtoupper(
                    $data['currency'],
                ),
            )
            ->first();
    }

    public function updateSpendingLimit(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        $data = $request->validate([
            'active' => [
                'required',
                'boolean',
            ],
        ]);

        app(ControlRecordGuards::class)->tenantRecord(
            'department_spending_limits',
            $record,
            $organizationId,
        );

        DB::table(
            'department_spending_limits',
        )
            ->where('id', $record)
            ->update([
                'active' => $data['active'],
                'updated_at' => now(),
            ]);

        return app(ControlRecordGuards::class)->tenantRecord(
            'department_spending_limits',
            $record,
            $organizationId,
        );
    }
}
