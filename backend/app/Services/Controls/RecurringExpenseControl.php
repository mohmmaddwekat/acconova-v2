<?php

namespace App\Services\Controls;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Recurring expenses: list, create and update.
 */
class RecurringExpenseControl
{
    public function recurringExpenses(
        int $organizationId,
    ): array {
        return DB::table(
            'recurring_expenses as recurring',
        )
            ->leftJoin(
                'departments as department',
                'department.id',
                '=',
                'recurring.department_id',
            )
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'recurring.party_id',
            )
            ->where(
                'recurring.organization_id',
                $organizationId,
            )
            ->orderByDesc(
                'recurring.active',
            )
            ->orderBy(
                'recurring.next_due_on',
            )
            ->get([
                'recurring.*',
                'department.name as department',
                'party.name as party_name',
                'party.company_name',
            ])
            ->map(function ($row): array {
                $nextDue =
                    CarbonImmutable::parse(
                        $row->next_due_on,
                    );

                return [
                    ...((array) $row),
                    'party' => $row->company_name
                        ?: $row->party_name,
                    'days_until_due' => CarbonImmutable::today()
                        ->diffInDays(
                            $nextDue,
                            false,
                        ),
                    'forecast_next_30' => $row->active
                        && $nextDue->lte(
                            CarbonImmutable::today()
                                ->addDays(30),
                        )
                            ? (string) $row->amount
                            : '0.0000',
                ];
            })
            ->all();
    }

    public function storeRecurringExpense(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'title' => [
                'required',
                'string',
                'max:180',
            ],
            'department_id' => [
                'nullable',
                'integer',
            ],
            'party_id' => [
                'nullable',
                'integer',
            ],
            'amount' => [
                'required',
                'numeric',
                'gt:0',
            ],
            'currency' => [
                'required',
                'regex:/^[A-Z]{3}$/',
            ],
            'frequency' => [
                'required',
                Rule::in([
                    'weekly',
                    'monthly',
                    'quarterly',
                    'yearly',
                ]),
            ],
            'next_due_on' => [
                'required',
                'date_format:Y-m-d',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        if (! empty($data['department_id'])) {
            app(ControlRecordGuards::class)->assertTenantRecord(
                'departments',
                (int) $data['department_id'],
                $organizationId,
            );
        }

        if (! empty($data['party_id'])) {
            app(ControlRecordGuards::class)->assertTenantRecord(
                'parties',
                (int) $data['party_id'],
                $organizationId,
            );
        }

        $id = DB::table(
            'recurring_expenses',
        )->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'currency' => strtoupper(
                $data['currency'],
            ),
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table(
            'recurring_expenses',
        )->where(
            'id',
            $id,
        )->first();
    }

    public function updateRecurringExpense(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        $data = $request->validate([
            'active' => [
                'nullable',
                'boolean',
            ],
            'advance_next_due' => [
                'nullable',
                'boolean',
            ],
        ]);

        $current = app(ControlRecordGuards::class)->tenantRecord(
            'recurring_expenses',
            $record,
            $organizationId,
        );

        $nextDue =
            CarbonImmutable::parse(
                $current->next_due_on,
            );

        if (
            $data['advance_next_due']
            ?? false
        ) {
            $nextDue = match (
                $current->frequency
            ) {
                'weekly' => $nextDue->addWeek(),
                'quarterly' => $nextDue->addMonths(3),
                'yearly' => $nextDue->addYear(),
                default => $nextDue->addMonth(),
            };
        }

        DB::table(
            'recurring_expenses',
        )
            ->where('id', $record)
            ->update([
                ...(
                    array_key_exists(
                        'active',
                        $data,
                    )
                        ? [
                            'active' => $data['active'],
                        ]
                        : []
                ),
                'next_due_on' => $nextDue->toDateString(),
                'updated_at' => now(),
            ]);

        return app(ControlRecordGuards::class)->tenantRecord(
            'recurring_expenses',
            $record,
            $organizationId,
        );
    }
}
