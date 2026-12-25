<?php

namespace App\Services\Controls;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Budgets: list and create.
 */
class BudgetControl
{
    public function budgets(
        int $organizationId,
    ): array {
        return DB::table(
            'department_budgets as budget',
        )
            ->join(
                'departments as department',
                'department.id',
                '=',
                'budget.department_id',
            )
            ->where(
                'budget.organization_id',
                $organizationId,
            )
            ->orderByDesc(
                'budget.month',
            )
            ->orderBy(
                'department.name',
            )
            ->get([
                'budget.*',
                'department.name as department',
            ])
            ->map(
                function ($row) use (
                    $organizationId,
                ): array {
                    $actual =
                        app(ControlInsights::class)->departmentSpend(
                            $organizationId,
                            (int) $row->department_id,
                            (string) $row->currency,
                            CarbonImmutable::parse(
                                $row->month,
                            ),
                        );

                    $budget =
                        (float) $row->amount;

                    return [
                        ...((array) $row),
                        'actual' => number_format(
                            $actual,
                            4,
                            '.',
                            '',
                        ),
                        'variance' => number_format(
                            $budget - $actual,
                            4,
                            '.',
                            '',
                        ),
                        'usage_percent' => $budget > 0
                                ? round(
                                    $actual
                                        / $budget
                                        * 100,
                                    2,
                                )
                                : 0,
                    ];
                },
            )
            ->all();
    }

    public function storeBudget(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'department_id' => [
                'required',
                'integer',
            ],
            'month' => [
                'required',
                'date_format:Y-m',
            ],
            'amount' => [
                'required',
                'numeric',
                'min:0',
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

        $month = CarbonImmutable::createFromFormat(
            'Y-m-d',
            $data['month'].'-01',
        )->toDateString();

        DB::table('department_budgets')
            ->updateOrInsert([
                'organization_id' => $organizationId,
                'department_id' => (int) $data['department_id'],
                'month' => $month,
                'currency' => strtoupper(
                    $data['currency'],
                ),
            ], [
                'amount' => $data['amount'],
                'notes' => $data['notes']
                ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ]);

        return DB::table(
            'department_budgets',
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
                'month',
                $month,
            )
            ->where(
                'currency',
                strtoupper(
                    $data['currency'],
                ),
            )
            ->first();
    }
}
