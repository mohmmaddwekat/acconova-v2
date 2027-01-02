<?php

namespace App\Services\Reports;

final class ProfitPreview
{
    public static function forStatement(array $statement): ?array
    {
        $current = $statement['totals'];
        if ($current['net_profit'] !== null) {
            return null;
        }
        $estimate = $statement['estimate'] ?? null;
        $items = collect($estimate['items'] ?? []);
        $complete = collect($statement['months'])->whereNotNull('net_profit');
        if ($items->isNotEmpty() && $items->every(fn ($item) => $item['price'] > 0)) {
            $net = $estimate['before_missing_costs'] - $items->sum(fn ($item) => $item['price'] * $item['quantity']);

            return [
                'kind' => 'estimate',
                'net' => round($net, 2),
                'gross' => round($net + $current['expenses_total'] + $current['wages'], 2),
            ];
        }
        if ($complete->isNotEmpty()) {
            return [
                'kind' => 'partial',
                'net' => round($complete->sum('net_profit'), 2),
                'gross' => round($complete->sum('gross_profit'), 2),
                'complete' => $complete->count(),
                'total' => count($statement['months']),
            ];
        }

        return null;
    }
}
