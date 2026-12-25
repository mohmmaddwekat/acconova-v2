<?php

namespace App\Services\Finance;

use App\Models\FinancialDocument;
use Illuminate\Support\Collection;

class FinanceDocumentSummary
{
    /**
     * Totals shown above the invoice list.
     *
     * @param  Collection<int, FinancialDocument>  $rows
     * @return array<string, mixed>
     */
    public function from(Collection $rows): array
    {
        $overdue = $rows->whereIn('status', ['issued', 'partially_paid'])
            ->filter(fn (FinancialDocument $row): bool => $row->due_date !== null && $row->due_date->lt(today()));

        return [
            'count' => $rows->count(),
            'total' => $this->money($rows->sum(fn ($row) => (float) $row->total)),
            'paid' => $this->money($rows->sum(fn ($row) => (float) $row->paid_total)),
            'outstanding' => $this->money($rows->sum(fn ($row) => (float) $row->balance_due)),
            'paid_count' => $rows->whereIn('status', ['paid', 'overpaid'])->count(),
            'open_count' => $rows->whereIn('status', ['issued', 'partially_paid'])->count(),
            'overdue' => $overdue->count(),
            'overdue_by_currency' => $overdue->groupBy('currency')->map(fn ($group, $currency): array => [
                'currency' => $currency,
                'amount' => $this->money($group->sum('balance_due')),
            ])->values(),
            'overdue_amount' => $this->money($overdue->sum(fn (FinancialDocument $row): float => (float) $row->balance_due)),
        ];
    }

    private function money(mixed $amount): string
    {
        return number_format((float) $amount, 4, '.', '');
    }
}
