<?php

namespace App\Services\Finance;

use Illuminate\Support\Collection;

class CashMovementSummary
{
    /**
     * Totals of the filtered movements. Cheques that bounced or were
     * cancelled never count as collected or paid money.
     *
     * @param  Collection<int, object>  $groups  the aggregated rows of CashMovementQuery::summaryGroups
     * @return array<string, mixed>
     */
    public function from(Collection $groups): array
    {
        $effectivePosted = $groups
            ->where('status', 'posted')
            ->where('is_original', 1)
            ->filter(
                fn (object $group): bool => $group->method !== 'check'
                    || ! in_array($group->check_status, ['bounced', 'cancelled'], true),
            );

        return [
            'count' => (int) $groups->sum('row_count'),
            'posted_incoming' => $this->money($effectivePosted->where('direction', 'incoming')->sum('total_amount')),
            'posted_outgoing' => $this->money($effectivePosted->where('direction', 'outgoing')->sum('total_amount')),
            'drafts' => (int) $groups->where('status', 'draft')->sum('row_count'),
            'reversed' => (int) $groups->where('status', 'reversed')->sum('row_count'),
            'methods' => $effectivePosted
                ->groupBy('method')
                ->map(fn ($methodGroups): array => [
                    'count' => (int) $methodGroups->sum('row_count'),
                    'amount' => $this->money($methodGroups->sum('total_amount')),
                ])
                ->all(),
        ];
    }

    private function money(mixed $amount): string
    {
        return number_format((float) $amount, 4, '.', '');
    }
}
