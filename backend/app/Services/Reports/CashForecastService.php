<?php

namespace App\Services\Reports;

use App\Exceptions\SafeValidationException;
use App\Models\Party;
use App\Services\Parties\PartyBalanceSummary;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What is known to come in and go out over the next weeks: cheques waiting for their date, invoices that have a due
 * date, repeating payments and expenses, and the wages that will be earned. An invoice with no due date is not
 * forecast (there is no date to put it on), so it is reported separately.
 */
class CashForecastService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PartyBalanceSummary $balances,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forecast(CarbonImmutable $from, int $weeks = 8): array
    {
        $currency = app(LegacyReportCurrencyGuard::class)->assertCurrentCurrency();
        foreach (['payment_plans', 'recurring_expenses'] as $table) {
            if (DB::table($table)->where('organization_id', $this->tenant->id())->where('active', true)
                ->where('currency', '!=', $currency)->exists()) {
                throw SafeValidationException::forField('currency', 'legacy_report_currency_unavailable');
            }
        }
        $end = $from->addDays($weeks * 7 - 1);
        $items = [];

        foreach ($this->cheques($from, $end) as $item) {
            $items[] = $item;
        }

        foreach ($this->invoices($from, $end) as $item) {
            $items[] = $item;
        }

        foreach ($this->repeating($from, $end) as $item) {
            $items[] = $item;
        }

        foreach ($this->payroll($from, $end) as $item) {
            $items[] = $item;
        }

        usort($items, fn (array $a, array $b): int => [$a['date'], $a['label']] <=> [$b['date'], $b['label']]);

        $daily = [];
        $balance = 0;
        foreach ($items as $item) {
            $balance += ($item['direction'] === 'in' ? 1 : -1) * (int) round($item['amount'] * 100);
            $daily[$item['date']] = $balance / 100;
        }
        $minimum = min([0, ...array_values($daily)]);
        $weekRows = [];
        $running = 0.0;

        for ($index = 0; $index < $weeks; $index++) {
            $start = $from->addDays($index * 7);
            $stop = $start->addDays(6);
            $in = 0.0;
            $out = 0.0;

            foreach ($items as $item) {
                if ($item['date'] >= $start->toDateString() && $item['date'] <= $stop->toDateString()) {
                    $item['direction'] === 'in' ? $in += $item['amount'] : $out += $item['amount'];
                }
            }

            $running += $in - $out;
            $weekRows[] = [
                'from' => $start->toDateString(),
                'to' => $stop->toDateString(),
                'in' => round($in, 2),
                'out' => round($out, 2),
                'net' => round($in - $out, 2),
                'cumulative' => round($running, 2),
            ];
        }

        $totalIn = array_sum(array_column($weekRows, 'in'));
        $totalOut = array_sum(array_column($weekRows, 'out'));

        return [
            'from' => $from->toDateString(),
            'to' => $end->toDateString(),
            'weeks' => $weekRows,
            'totals' => ['in' => round($totalIn, 2), 'out' => round($totalOut, 2), 'net' => round($totalIn - $totalOut, 2)],
            'items' => $items,
            'daily' => $daily,
            'required_opening' => -$minimum,
            'lowest_date' => $minimum < 0 ? array_search($minimum, $daily, true) : null,
            'currency' => $currency,
            'unscheduled' => $this->unscheduled(),
        ];
    }

    /** @return list<array{date: string, direction: string, kind: string, label: string, amount: float}> */
    private function cheques(CarbonImmutable $from, CarbonImmutable $end): array
    {
        return DB::table('cash_movements as m')
            ->leftJoin('parties as p', 'p.id', '=', 'm.party_id')
            ->where('m.organization_id', $this->tenant->id())
            ->where('m.method', 'check')
            ->where('m.status', 'posted')
            ->where('m.check_status', 'pending')
            ->whereBetween('m.check_due_date', [$from->toDateString(), $end->toDateString()])
            ->get(['m.direction', 'm.check_number', 'm.check_due_date', 'm.amount', 'p.name', 'p.company_name'])
            ->map(fn ($row): array => [
                'date' => substr((string) $row->check_due_date, 0, 10),
                'direction' => $row->direction === 'incoming' ? 'in' : 'out',
                'kind' => 'cheque',
                'label' => trim(($row->company_name ?: $row->name ?: '').' '.($row->check_number ? '#'.$row->check_number : '')),
                'amount' => (float) $row->amount,
            ])
            ->all();
    }

    /** @return list<array{date: string, direction: string, kind: string, label: string, amount: float}> */
    private function invoices(CarbonImmutable $from, CarbonImmutable $end): array
    {
        return DB::table('financial_documents as d')
            ->leftJoin('parties as p', 'p.id', '=', 'd.party_id')
            ->where('d.organization_id', $this->tenant->id())
            ->whereIn('d.kind', ['sale_invoice', 'purchase_invoice'])
            ->whereIn('d.status', ['issued', 'partially_paid'])
            ->where('d.balance_due', '>', 0)
            ->whereBetween('d.due_date', [$from->toDateString(), $end->toDateString()])
            ->get(['d.kind', 'd.number', 'd.due_date', 'd.balance_due', 'p.name', 'p.company_name'])
            ->map(fn ($row): array => [
                'date' => substr((string) $row->due_date, 0, 10),
                'direction' => $row->kind === 'sale_invoice' ? 'in' : 'out',
                'kind' => 'invoice',
                'label' => trim(($row->company_name ?: $row->name ?: '').' '.$row->number),
                'amount' => (float) $row->balance_due,
            ])
            ->all();
    }

    /** @return list<array{date: string, direction: string, kind: string, label: string, amount: float}> */
    private function repeating(CarbonImmutable $from, CarbonImmutable $end): array
    {
        $items = [];

        $plans = DB::table('payment_plans')
            ->where('organization_id', $this->tenant->id())
            ->where('active', true)
            ->whereNotNull('next_due_on')
            ->get(['title', 'direction', 'amount', 'frequency', 'next_due_on', 'interval_count']);

        foreach ($plans as $plan) {
            foreach ($this->occurrences((string) $plan->next_due_on, (string) $plan->frequency, (int) ($plan->interval_count ?: 1), $from, $end) as $date) {
                $items[] = ['date' => $date, 'direction' => $plan->direction === 'incoming' ? 'in' : 'out', 'kind' => 'repeating', 'label' => (string) $plan->title, 'amount' => (float) $plan->amount];
            }
        }

        $expenses = DB::table('recurring_expenses')
            ->where('organization_id', $this->tenant->id())
            ->where('active', true)
            ->whereNotNull('next_due_on')
            ->get(['title', 'amount', 'frequency', 'next_due_on']);

        foreach ($expenses as $expense) {
            foreach ($this->occurrences((string) $expense->next_due_on, (string) $expense->frequency, 1, $from, $end) as $date) {
                $items[] = ['date' => $date, 'direction' => 'out', 'kind' => 'repeating', 'label' => (string) $expense->title, 'amount' => (float) $expense->amount];
            }
        }

        return $items;
    }

    /**
     * Wages are earned every month whether or not they are paid on a set day, so the forecast puts the average of
     * the last three full months on each month end inside the range.
     *
     * @return list<array{date: string, direction: string, kind: string, label: string, amount: float}>
     */
    private function payroll(CarbonImmutable $from, CarbonImmutable $end): array
    {
        $monthStart = $from->startOfMonth();

        $earned = (float) DB::table('staff_entries')
            ->where('organization_id', $this->tenant->id())
            ->whereNull('deleted_at')
            ->whereIn('kind', ['work', 'overtime', 'bonus', 'allowance', 'monthly_allowance', 'deduction'])
            ->whereBetween('occurred_on', [$monthStart->subMonths(3)->toDateString(), $monthStart->subDay()->toDateString()])
            ->sum('amount');

        $monthly = $earned / 3;

        if ($monthly <= 0.005) {
            return [];
        }

        $items = [];

        for ($month = $monthStart; $month->lte($end); $month = $month->addMonth()) {
            $date = $month->endOfMonth()->startOfDay();

            if ($date->gte($from) && $date->lte($end)) {
                $items[] = ['date' => $date->toDateString(), 'direction' => 'out', 'kind' => 'payroll', 'label' => 'payroll', 'amount' => round($monthly, 2)];
            }
        }

        return $items;
    }

    /** @return list<string> */
    private function occurrences(string $first, string $frequency, int $interval, CarbonImmutable $from, CarbonImmutable $end): array
    {
        $date = CarbonImmutable::parse(substr($first, 0, 10))->startOfDay();
        $dates = [];

        $anchor = $date;
        $interval = max(1, $interval);
        for ($step = 1; $date->lte($end); $step++) {
            if ($date->gte($from)) {
                $dates[] = $date->toDateString();
            }

            $date = match ($frequency) {
                'daily' => $date->addDays($interval),
                'weekly' => $date->addWeeks($interval),
                'quarterly' => $anchor->addMonthsNoOverflow(3 * $interval * $step),
                'yearly' => $anchor->addYearsNoOverflow($interval * $step),
                'monthly' => $anchor->addMonthsNoOverflow($interval * $step),
                default => $end->addDay(),
            };
        }

        return $dates;
    }

    /**
     * What customers owe and what is owed to suppliers today, less the part that sits on invoices with a due date
     * (those are in the forecast). What is left has no date to put it on.
     *
     * @return array{receivables: float, payables: float}
     */
    private function unscheduled(): array
    {
        $positions = collect($this->balances->forParties(Party::query()->get(['id']), true, true, true));

        $dated = fn (string $kind): float => (float) DB::table('financial_documents')
            ->where('organization_id', $this->tenant->id())
            ->where('kind', $kind)
            ->whereIn('status', ['issued', 'partially_paid'])
            ->where('balance_due', '>', 0)
            ->whereNotNull('due_date')
            ->sum('balance_due');

        return [
            'receivables' => round(max(0.0, (float) $positions->sum('owed_to_us') - $dated('sale_invoice')), 2),
            'payables' => round(max(0.0, (float) $positions->sum('we_owe') - $dated('purchase_invoice')), 2),
        ];
    }
}
