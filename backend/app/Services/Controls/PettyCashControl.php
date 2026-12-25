<?php

namespace App\Services\Controls;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Petty cash funds and their balances.
 */
class PettyCashControl
{
    public function pettyCash(
        int $organizationId,
    ): array {
        return DB::table(
            'petty_cash_funds as fund',
        )
            ->leftJoin(
                'departments as department',
                'department.id',
                '=',
                'fund.department_id',
            )
            ->leftJoin(
                'users as custodian',
                'custodian.id',
                '=',
                'fund.custodian_user_id',
            )
            ->where(
                'fund.organization_id',
                $organizationId,
            )
            ->orderByDesc(
                'fund.active',
            )
            ->orderBy(
                'fund.name',
            )
            ->get([
                'fund.*',
                'department.name as department',
                'custodian.name as custodian',
            ])
            ->map(
                function ($row) use (
                    $organizationId,
                ): array {
                    $balance =
                        $this->pettyCashBalance(
                            $organizationId,
                            $row,
                        );

                    $outThisMonth =
                        (float) DB::table(
                            'petty_cash_transactions',
                        )
                            ->where(
                                'organization_id',
                                $organizationId,
                            )
                            ->where(
                                'petty_cash_fund_id',
                                $row->id,
                            )
                            ->where(
                                'direction',
                                'out',
                            )
                            ->whereYear(
                                'transaction_date',
                                now()->year,
                            )
                            ->whereMonth(
                                'transaction_date',
                                now()->month,
                            )
                            ->sum('amount');

                    return [
                        ...((array) $row),
                        'balance' => number_format(
                            $balance,
                            4,
                            '.',
                            '',
                        ),
                        'spent_this_month' => number_format(
                            $outThisMonth,
                            4,
                            '.',
                            '',
                        ),
                    ];
                },
            )
            ->all();
    }

    public function storePettyCashFund(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:160',
                Rule::unique(
                    'petty_cash_funds',
                    'name',
                )->where(
                    'organization_id',
                    $organizationId,
                ),
            ],
            'department_id' => [
                'nullable',
                'integer',
            ],
            'limit_amount' => [
                'required',
                'numeric',
                'gt:0',
            ],
            'opening_balance' => [
                'nullable',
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

        if (! empty($data['department_id'])) {
            app(ControlRecordGuards::class)->assertTenantRecord(
                'departments',
                (int) $data['department_id'],
                $organizationId,
            );
        }

        $opening =
            (float) (
                $data['opening_balance']
                ?? 0
            );

        if (
            $opening
            > (float) $data['limit_amount']
                + 0.00005
        ) {
            throw ValidationException::withMessages([
                'opening_balance' => [
                    'Opening balance cannot exceed the fund limit.',
                ],
            ]);
        }

        $id = DB::table(
            'petty_cash_funds',
        )->insertGetId([
            'organization_id' => $organizationId,
            'department_id' => $data['department_id']
                ?? null,
            'custodian_user_id' => $request->user()->id,
            'name' => $data['name'],
            'currency' => strtoupper(
                $data['currency'],
            ),
            'limit_amount' => $data['limit_amount'],
            'opening_balance' => $opening,
            'active' => true,
            'notes' => $data['notes']
                ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table(
            'petty_cash_funds',
        )->where(
            'id',
            $id,
        )->first();
    }

    public function updatePettyCashFund(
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
            'petty_cash_funds',
            $record,
            $organizationId,
        );

        DB::table('petty_cash_funds')
            ->where('id', $record)
            ->update([
                'active' => $data['active'],
                'updated_at' => now(),
            ]);

        return app(ControlRecordGuards::class)->tenantRecord(
            'petty_cash_funds',
            $record,
            $organizationId,
        );
    }

    public function pettyCashBalance(
        int $organizationId,
        object $fund,
    ): float {
        $incoming =
            (float) DB::table(
                'petty_cash_transactions',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->where(
                    'petty_cash_fund_id',
                    $fund->id,
                )
                ->where(
                    'direction',
                    'in',
                )
                ->sum('amount');

        $outgoing =
            (float) DB::table(
                'petty_cash_transactions',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->where(
                    'petty_cash_fund_id',
                    $fund->id,
                )
                ->where(
                    'direction',
                    'out',
                )
                ->sum('amount');

        return (float) $fund->opening_balance
            + $incoming
            - $outgoing;
    }
}
