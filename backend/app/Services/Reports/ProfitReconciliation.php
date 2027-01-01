<?php

namespace App\Services\Reports;

use App\Services\Finance\LedgerReportService;
use Carbon\CarbonImmutable;

final class ProfitReconciliation
{
    public function __construct(private readonly LedgerReportService $ledger) {}

    public function forRange(CarbonImmutable $from, CarbonImmutable $to, string $currency): ?array
    {
        $trial = $this->ledger->trialBalance($from, $to, $currency);
        if ($trial['accounts'] === []) {
            return null;
        }

        $income = $this->ledger->incomeStatement($from, $to, $currency);
        $opening = $closing = $equity = 0.0;
        $movements = [];
        $unknown = [];
        foreach ($trial['accounts'] as $account) {
            $change = round($account['closing'] - $account['opening'], 4);
            switch ($account['type']) {
                case 'asset':
                case 'liability':
                    // Trial balance liabilities already carry a negative sign.
                    $opening += $account['opening'];
                    $closing += $account['closing'];
                    break;
                case 'equity':
                    $equity -= $change;
                    break;
                case 'other':
                    $unknown[] = $account['code'];

                    continue 2;
                default:
                    continue 2;
            }
            $movements[$account['code']] = $change;
        }

        $net = round($closing - $opening - $equity, 4);
        $cash = $movements['1000'] ?? 0;
        unset($movements['1000']);
        $effects = [];
        foreach ($trial['accounts'] as $account) {
            $change = $movements[$account['code']] ?? 0;
            if ($change != 0) {
                $effects[] = ['code' => $account['code'], 'name' => $account['name'], 'amount' => -$change];
            }
        }

        return [
            'net' => $income['net_profit'],
            'revenue' => $income['revenue'],
            'other_income' => $income['other_income_total'],
            'expenses' => $income['expenses_total'],
            'cost' => $income['cost_of_goods'],
            'opening' => round($opening, 4),
            'closing' => round($closing, 4),
            'equity_change' => round($equity, 4),
            'by_assets' => $net,
            'difference' => round($net - $income['net_profit'], 4),
            'balanced' => $trial['balanced'] && ! $unknown,
            'unknown' => $unknown,
            'cash_change' => $cash,
            'effects' => $effects,
            'inventory_opening' => collect($trial['accounts'])->firstWhere('code', '1200')['opening'] ?? null,
            'inventory_closing' => collect($trial['accounts'])->firstWhere('code', '1200')['closing'] ?? null,
        ];
    }
}
