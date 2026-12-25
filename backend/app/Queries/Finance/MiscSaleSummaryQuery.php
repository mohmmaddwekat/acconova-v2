<?php

namespace App\Queries\Finance;

use App\Models\FinancialDocument;
use Illuminate\Support\Collection;

class MiscSaleSummaryQuery
{
    /**
     * Count and total of walk-in sales for today, the last 7 days and the last 30 days.
     * Cancelled and replaced invoices are left out.
     *
     * @return array{today: array{count: int, total: string}, week: array{count: int, total: string}, month: array{count: int, total: string}}
     */
    public function totals(): array
    {
        $rows = FinancialDocument::query()
            ->where('is_misc_sale', true)
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid'])
            ->get(['issue_date', 'total']);

        $today = today();
        $within = fn (int $days): Collection => $rows->filter(fn ($row): bool => $row->issue_date->gte($today->copy()->subDays($days)));
        $sum = fn (Collection $set): string => number_format((float) $set->sum(fn ($row): float => (float) $row->total), 4, '.', '');
        $period = fn (int $days): array => ['count' => $within($days)->count(), 'total' => $sum($within($days))];

        return ['today' => $period(0), 'week' => $period(6), 'month' => $period(29)];
    }
}
