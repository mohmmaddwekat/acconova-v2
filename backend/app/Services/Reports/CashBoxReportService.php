<?php

namespace App\Services\Reports;

use App\Services\Finance\AccountOpeningService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CashBoxReportService
{
    public function __construct(private readonly TenantContext $tenant, private readonly AccountOpeningService $openings, private readonly CashBoxLedger $ledger) {}

    public function forRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $organization = (int) $this->tenant->id();
        $currency = strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
        $opening = $this->openings->current();
        $openingDate = $opening['date'];
        $openingAmount = (float) ($opening['balances']['1000'] ?? 0);
        $start = $from->toDateString();
        $end = $to->toDateString();

        $ledger = $this->ledger->query($organization, $currency, $openingDate, $end);
        $before = (float) (clone $ledger)->where('movement_day', '<', $start)
            ->selectRaw('coalesce(sum(incoming - outgoing), 0) as net')->value('net');
        $otherBefore = (float) (clone $ledger)->where('movement_day', '<', $start)->where('method', 'other')
            ->selectRaw('coalesce(sum(incoming - outgoing), 0) as net')->value('net');
        $rows = (clone $ledger)->where('movement_day', '>=', $start)
            ->selectRaw('source, category, method, count(*) as entry_count, sum(incoming) as incoming, sum(outgoing) as outgoing')
            ->groupBy('source', 'category', 'method')->get();

        $categories = $methods = $sources = [];
        $incoming = $outgoing = $staffPaid = 0.0;
        foreach ($rows as $row) {
            $categories[$row->category] ??= ['incoming' => 0.0, 'outgoing' => 0.0];
            $methods[$row->method] ??= ['incoming' => 0.0, 'outgoing' => 0.0];
            $sources[$row->source] ??= ['incoming' => 0.0, 'outgoing' => 0.0, 'count' => 0];
            foreach (['incoming', 'outgoing'] as $side) {
                $amount = (float) $row->{$side};
                $categories[$row->category][$side] += $amount;
                $methods[$row->method][$side] += $amount;
                $sources[$row->source][$side] += $amount;
            }
            $sources[$row->source]['count'] += (int) $row->entry_count;
            $incoming += (float) $row->incoming;
            $outgoing += (float) $row->outgoing;
            if ($row->source === 'staff') {
                $staffPaid += (float) $row->outgoing;
            }
        }

        // Outstanding instruments are a position at the end date, not period turnover.
        // Current cheque status is used; historical clearing dates are not available.
        $pending = DB::table('cash_movements')->where('organization_id', $organization)
            ->where('currency', $currency)->where('status', 'posted')->whereNull('reversal_of_id')
            ->when($openingDate, fn ($q) => $q->whereDate('movement_date', '>=', $openingDate))
            ->whereDate('movement_date', '<=', $end)
            ->where('method', 'check')->where(fn ($q) => $q->where('check_status', 'pending')->orWhereNull('check_status'))
            ->selectRaw('direction, sum(amount) as amount')->groupBy('direction')->pluck('amount', 'direction');

        $startBalance = $before + ($openingDate && $openingDate < $start ? $openingAmount : 0);
        $openingInPeriod = $openingDate && $openingDate >= $start && $openingDate <= $end ? $openingAmount : 0;
        $list = static function (array $groups): array {
            ksort($groups);

            return array_map(static fn ($key, $row) => ['key' => $key, 'incoming' => round($row['incoming'], 2), 'outgoing' => round($row['outgoing'], 2), 'net' => round($row['incoming'] - $row['outgoing'], 2), ...(isset($row['count']) ? ['count' => $row['count']] : [])], array_keys($groups), array_values($groups));
        };

        $other = $methods['other'] ?? ['incoming' => 0.0, 'outgoing' => 0.0];
        $otherNet = $other['incoming'] - $other['outgoing'];
        $closing = $startBalance + $openingInPeriod + $incoming - $outgoing;

        return [
            'other_bridge' => [
                'opening_effect' => round($otherBefore, 2),
                'incoming' => round($other['incoming'], 2),
                'outgoing' => round($other['outgoing'], 2),
                'net' => round($otherNet, 2),
                'opening_without_other' => round($startBalance - $otherBefore, 2),
                'closing_without_other' => round($closing - $otherBefore - $otherNet, 2),
            ],
            'from' => $start, 'to' => $end, 'currency' => $currency,
            'opening_date' => $openingDate, 'opening_in_period' => round($openingInPeriod, 2),
            'opening' => round($startBalance, 2),
            'incoming' => round($incoming, 2), 'outgoing' => round($outgoing, 2),
            'net' => round($incoming - $outgoing, 2),
            'closing' => round($startBalance + $openingInPeriod + $incoming - $outgoing, 2),
            'staff_paid' => round($staffPaid, 2),
            'pending_in' => round((float) ($pending['incoming'] ?? 0), 2),
            'pending_out' => round((float) ($pending['outgoing'] ?? 0), 2),
            'categories' => $list($categories), 'methods' => $list($methods), 'sources' => $list($sources),
        ];
    }
}
