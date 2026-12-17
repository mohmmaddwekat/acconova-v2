<?php

namespace App\Services\Reports;

use App\Services\Finance\LedgerAccounts;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class LedgerActivityReportService
{
    public function equity(int $organization, string $from, string $to): array
    {
        $rows = $this->lines($organization, $to)
            ->where(fn ($query) => $query->whereIn('l.account_code', ['3000', '3010', '3100'])->orWhere('l.account_code', 'like', '4%')->orWhere('l.account_code', 'like', '5%'))
            ->groupBy('e.currency', 'l.account_code')
            ->selectRaw('e.currency, l.account_code as account')
            ->selectRaw('SUM(CASE WHEN e.entry_date < ? THEN l.credit - l.debit ELSE 0 END) as opening', [$from])
            ->selectRaw('SUM(CASE WHEN e.entry_date >= ? THEN l.credit - l.debit ELSE 0 END) as movement', [$from])
            ->orderBy('e.currency')->get()->groupBy('currency');

        return $rows->map(function ($currencyRows, $currency): array {
            $accounts = [];
            foreach (['3000', '3010', '3100', 'earnings'] as $key) {
                $matching = $key === 'earnings'
                    ? $currencyRows->filter(fn ($row): bool => str_starts_with($row->account, '4') || str_starts_with($row->account, '5'))
                    : $currencyRows->where('account', $key);
                $opening = round((float) $matching->sum('opening'), 4);
                $movement = round((float) $matching->sum('movement'), 4);
                $accounts[] = ['account' => $key, 'opening' => $opening, 'movement' => $movement, 'closing' => round($opening + $movement, 4)];
            }

            return [
                'currency' => $currency,
                'accounts' => $accounts,
                'opening' => round(array_sum(array_column($accounts, 'opening')), 4),
                'movement' => round(array_sum(array_column($accounts, 'movement')), 4),
                'closing' => round(array_sum(array_column($accounts, 'closing')), 4),
            ];
        })->values()->all();
    }

    public function daily(int $organization, string $account, string $from, string $to): array
    {
        $query = $this->lines($organization, $to)->where('l.account_code', $account);
        $opening = (clone $query)->where('e.entry_date', '<', $from)
            ->groupBy('e.currency')->selectRaw('e.currency, SUM(l.debit - l.credit) as balance')->pluck('balance', 'currency');
        $days = (clone $query)->where('e.entry_date', '>=', $from)
            ->groupBy('e.currency')->groupByRaw('date(e.entry_date)')->orderBy('day')
            ->selectRaw('e.currency, date(e.entry_date) as day, SUM(l.debit) as debit, SUM(l.credit) as credit, COUNT(DISTINCT e.id) as entries')
            ->get()->groupBy('currency');
        $currencies = $opening->keys()->merge($days->keys())->unique()->sort()->values();

        return $currencies->map(function ($currency) use ($opening, $days): array {
            $initial = round((float) $opening->get($currency, 0), 4);
            $balance = $initial;
            $debit = $credit = 0.0;
            $rows = $days->get($currency, collect())->map(function ($row) use (&$balance, &$debit, &$credit): array {
                $start = $balance;
                $dayDebit = round((float) $row->debit, 4);
                $dayCredit = round((float) $row->credit, 4);
                $debit += $dayDebit;
                $credit += $dayCredit;
                $balance = round($start + $dayDebit - $dayCredit, 4);

                return ['day' => substr((string) $row->day, 0, 10), 'opening' => $start, 'debit' => $dayDebit, 'credit' => $dayCredit, 'closing' => $balance, 'entries' => (int) $row->entries];
            })->values()->all();

            return ['currency' => $currency, 'opening' => $initial, 'debit' => round($debit, 4), 'credit' => round($credit, 4), 'closing' => $balance, 'days' => $rows];
        })->all();
    }

    public function accounts(): array
    {
        return array_map(fn ($code): string => (string) $code, array_keys(LedgerAccounts::ALL));
    }

    private function lines(int $organization, string $to): Builder
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('e.organization_id', $organization)->whereDate('e.entry_date', '<=', $to);
    }
}
