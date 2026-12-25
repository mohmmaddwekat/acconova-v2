<?php

namespace App\Services\Finance\Cash;

use App\Models\CashMovement;
use App\Models\Department;
use App\Models\GovernmentObligation;
use App\Models\Party;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Spending limit and reference checks for cash movements.
 */
class CashMovementGuards
{
    public function assertDepartmentSpendingLimit(
        CashMovement $movement,
    ): void {
        if (
            $movement->direction !== 'outgoing'
            || ! $movement->department_id
            || $movement->reversal_of_id
        ) {
            return;
        }

        $limit = DB::table(
            'department_spending_limits',
        )
            ->where(
                'department_id',
                $movement->department_id,
            )
            ->where(
                'currency',
                $movement->currency,
            )
            ->where('active', true)
            ->first();

        if (! $limit) {
            return;
        }

        $date = $movement->movement_date
            ?? now();

        $spent = (float) CashMovement::query()
            ->where(
                'department_id',
                $movement->department_id,
            )
            ->where(
                'currency',
                $movement->currency,
            )
            ->where('direction', 'outgoing')
            ->where('status', 'posted')
            ->where('id', '!=', $movement->id)
            ->whereYear(
                'movement_date',
                $date->year,
            )
            ->whereMonth(
                'movement_date',
                $date->month,
            )
            ->where(function ($query): void {
                $query
                    ->where('method', '!=', 'check')
                    ->orWhereNull('check_status')
                    ->orWhereNotIn(
                        'check_status',
                        ['bounced', 'cancelled'],
                    );
            })
            ->sum('amount');

        $projected =
            $spent
            + (float) $movement->amount;

        if (
            $projected
            > (float) $limit->monthly_limit
                + 0.00005
        ) {
            throw ValidationException::withMessages([
                'department_id' => [
                    sprintf(
                        'This payment would exceed the department monthly spending limit. Current spend: %s %s. Limit: %s %s.',
                        number_format(
                            $spent,
                            4,
                            '.',
                            '',
                        ),
                        $movement->currency,
                        number_format(
                            (float) $limit->monthly_limit,
                            4,
                            '.',
                            '',
                        ),
                        $movement->currency,
                    ),
                ],
            ]);
        }
    }

    public function assertReferences(array $data): void
    {
        if ($data['party_id'] ?? null) {
            Party::query()
                ->withTrashed()
                ->findOrFail((int) $data['party_id']);
        }

        if ($data['department_id'] ?? null) {
            Department::query()
                ->findOrFail((int) $data['department_id']);
        }

        if ($data['government_obligation_id'] ?? null) {
            $obligation = GovernmentObligation::query()
                ->findOrFail((int) $data['government_obligation_id']);

            if (($data['direction'] ?? null) !== 'outgoing') {
                throw ValidationException::withMessages([
                    'government_obligation_id' => ['Government obligations can only be linked to outgoing payments.'],
                ]);
            }

            if (
                isset($data['currency'])
                && strtoupper((string) $data['currency']) !== strtoupper((string) $obligation->currency)
            ) {
                throw ValidationException::withMessages([
                    'currency' => ['Government obligation payments must use the obligation currency.'],
                ]);
            }
        }
    }
}
