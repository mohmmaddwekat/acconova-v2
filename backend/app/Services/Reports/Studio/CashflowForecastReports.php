<?php

namespace App\Services\Reports\Studio;

use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Studio cash flow forecast and the recurring items that feed it.
 */
class CashflowForecastReports
{
    public function cashflowForecast(Carbon $asOf): array
    {
        $org = app(TenantContext::class)->id();
        $rows = [];

        foreach ([7, 30, 60, 90] as $days) {
            $end = $asOf->copy()->addDays($days);

            $receivables = (float) DB::table('financial_documents')
                ->where('organization_id', $org)
                ->where('kind', 'sale_invoice')
                ->whereNotIn('status', ['draft', 'voided', 'superseded'])
                ->where('balance_due', '>', 0)
                ->whereBetween('due_date', [$asOf, $end])
                ->sum('balance_due');

            $payables = (float) DB::table('financial_documents')
                ->where('organization_id', $org)
                ->where('kind', 'purchase_invoice')
                ->whereNotIn('status', ['draft', 'voided', 'superseded'])
                ->where('balance_due', '>', 0)
                ->whereBetween('due_date', [$asOf, $end])
                ->sum('balance_due');

            $recurringExpenses = $this->forecastRecurringExpenses(
                $org,
                $asOf,
                $end,
            );

            $paymentPlansIn = $this->forecastPaymentPlans(
                $org,
                $asOf,
                $end,
                'incoming',
            );

            $paymentPlansOut = $this->forecastPaymentPlans(
                $org,
                $asOf,
                $end,
                'outgoing',
            );

            $expectedIn = $receivables + $paymentPlansIn;
            $expectedOut = $payables + $recurringExpenses + $paymentPlansOut;

            $rows[] = [
                'horizon_days' => $days,
                'receivables_in' => $receivables,
                'payment_plans_in' => $paymentPlansIn,
                'expected_in' => $expectedIn,
                'payables_out' => $payables,
                'recurring_expenses_out' => $recurringExpenses,
                'payment_plans_out' => $paymentPlansOut,
                'expected_out' => $expectedOut,
                'net_cashflow' => $expectedIn - $expectedOut,
            ];
        }

        return [
            'columns' => [
                'horizon_days',
                'receivables_in',
                'payment_plans_in',
                'expected_in',
                'payables_out',
                'recurring_expenses_out',
                'payment_plans_out',
                'expected_out',
                'net_cashflow',
            ],
            'rows' => $rows,
        ];
    }

    public function forecastRecurringExpenses(
        int $organizationId,
        Carbon $from,
        Carbon $to,
    ): float {
        $total = 0.0;

        $expenses = DB::table('recurring_expenses')
            ->where('organization_id', $organizationId)
            ->where('active', true)
            ->whereDate('next_due_on', '<=', $to)
            ->get([
                'amount',
                'frequency',
                'next_due_on',
            ]);

        foreach ($expenses as $expense) {
            $due = Carbon::parse($expense->next_due_on)->startOfDay();
            $iterations = 0;

            while ($due < $from && $iterations < 500) {
                $due = $this->advanceRecurringDate(
                    $due,
                    (string) $expense->frequency,
                    1,
                );
                $iterations++;
            }

            while ($due <= $to && $iterations < 500) {
                $total += (float) $expense->amount;
                $due = $this->advanceRecurringDate(
                    $due,
                    (string) $expense->frequency,
                    1,
                );
                $iterations++;
            }
        }

        return $total;
    }

    public function forecastPaymentPlans(
        int $organizationId,
        Carbon $from,
        Carbon $to,
        string $direction,
    ): float {
        $total = 0.0;

        $plans = DB::table('payment_plans')
            ->where('organization_id', $organizationId)
            ->where('active', true)
            ->where('direction', $direction)
            ->whereDate('next_due_on', '<=', $to)
            ->get([
                'amount',
                'frequency',
                'interval_count',
                'next_due_on',
            ]);

        foreach ($plans as $plan) {
            $due = Carbon::parse($plan->next_due_on)->startOfDay();
            $frequency = (string) $plan->frequency;
            $interval = max(1, (int) ($plan->interval_count ?? 1));
            $iterations = 0;

            while ($due < $from && $iterations < 500) {
                if ($frequency === 'once') {
                    break;
                }

                $due = $this->advanceRecurringDate(
                    $due,
                    $frequency,
                    $interval,
                );
                $iterations++;
            }

            if ($frequency === 'once') {
                if ($due >= $from && $due <= $to) {
                    $total += (float) $plan->amount;
                }

                continue;
            }

            while ($due <= $to && $iterations < 500) {
                if ($due >= $from) {
                    $total += (float) $plan->amount;
                }

                $due = $this->advanceRecurringDate(
                    $due,
                    $frequency,
                    $interval,
                );
                $iterations++;
            }
        }

        return $total;
    }

    public function advanceRecurringDate(
        Carbon $date,
        string $frequency,
        int $interval = 1,
    ): Carbon {
        return match ($frequency) {
            'daily' => $date->copy()->addDays($interval),
            'weekly' => $date->copy()->addWeeks($interval),
            'quarterly' => $date->copy()->addMonths(3 * $interval),
            'yearly' => $date->copy()->addYears($interval),
            default => $date->copy()->addMonths($interval),
        };
    }
}
