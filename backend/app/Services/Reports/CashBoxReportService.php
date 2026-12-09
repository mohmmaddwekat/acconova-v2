<?php

namespace App\Services\Reports;

use App\Services\Finance\AccountOpeningService;
use App\Services\Finance\PartnerCashEntries;
use App\Services\Finance\SavingsCashEntries;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CashBoxReportService
{
    public function __construct(private readonly TenantContext $tenant, private readonly AccountOpeningService $openings) {}

    public function forRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $currency = strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
        $opening = $this->openings->current();
        $openingDate = $opening['date'];
        $openingAmount = (float) ($opening['balances']['1000'] ?? 0);
        $start = $from->toDateString();
        $end = $to->toDateString();

        $movements = DB::table('cash_movements')
            ->where('organization_id', $this->tenant->id())
            ->where('currency', $currency)
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->when($openingDate, fn ($q) => $q->whereDate('movement_date', '>=', $openingDate))
            ->whereDate('movement_date', '<=', $end);

        // Unsettled cheques are instruments, not money in the cash box.
        $settled = (clone $movements)->where(fn ($q) => $q->where('method', '!=', 'check')
            ->orWhere(fn ($check) => $check->where('method', 'check')->where('check_status', 'cleared')));
        $before = (float) (clone $settled)->whereDate('movement_date', '<', $start)
            ->selectRaw("coalesce(sum(case when direction = 'incoming' then amount else -amount end), 0) as net")->value('net');

        $staff = DB::table('staff_entries as s')
            ->join('staff_members as m', 'm.id', '=', 's.staff_member_id')
            ->where('s.organization_id', $this->tenant->id())
            ->where('m.organization_id', $this->tenant->id())
            ->where('m.currency', $currency)
            ->whereNull('s.deleted_at')
            ->whereIn('kind', ['payment', 'advance'])
            ->when($openingDate, fn ($q) => $q->whereDate('occurred_on', '>=', $openingDate))
            ->whereDate('occurred_on', '<=', $end);

        $staffBefore = -(float) (clone $staff)->whereDate('occurred_on', '<', $start)->sum('amount');
        $staffPaid = -(float) (clone $staff)->whereDate('occurred_on', '>=', $start)->sum('amount');

        $partnerCash = PartnerCashEntries::query((int) $this->tenant->id(), $currency)
            ->when($openingDate, fn ($q) => $q->whereDate('pe.occurred_on', '>=', $openingDate))
            ->whereDate('pe.occurred_on', '<=', $end);
        $partnerBefore = (float) (clone $partnerCash)->whereDate('pe.occurred_on', '<', $start)
            ->selectRaw('coalesce(sum('.PartnerCashEntries::incomingSql().' - '.PartnerCashEntries::outgoingSql().'), 0) as net')->value('net');
        $partnerRows = (clone $partnerCash)->whereDate('pe.occurred_on', '>=', $start)
            ->selectRaw('pe.kind, pe.method, sum('.PartnerCashEntries::incomingSql().') as incoming, sum('.PartnerCashEntries::outgoingSql().') as outgoing')
            ->groupBy('pe.kind', 'pe.method')->get();

        $savings = SavingsCashEntries::query((int) $this->tenant->id(), $currency)
            ->when($openingDate, fn ($q) => $q->whereDate('se.occurred_on', '>=', $openingDate))
            ->whereDate('se.occurred_on', '<=', $end);
        $savingsBefore = (float) (clone $savings)->whereDate('se.occurred_on', '<', $start)
            ->selectRaw('coalesce(sum('.SavingsCashEntries::incomingSql().' - '.SavingsCashEntries::outgoingSql().'), 0) as net')->value('net');
        $savingsRows = (clone $savings)->whereDate('se.occurred_on', '>=', $start)
            ->selectRaw('se.kind, se.method, sum('.SavingsCashEntries::incomingSql().') as incoming, sum('.SavingsCashEntries::outgoingSql().') as outgoing')
            ->groupBy('se.kind', 'se.method')->get();

        $rows = (clone $settled)->whereDate('movement_date', '>=', $start)
            ->selectRaw('direction, method, category, sum(amount) as amount')
            ->groupBy('direction', 'method', 'category')->get();
        $categories = [];
        $methods = [];
        $incoming = $outgoing = 0.0;

        foreach ($rows as $row) {
            $side = $row->direction === 'incoming' ? 'incoming' : 'outgoing';
            $amount = (float) $row->amount;
            $categories[$row->category] ??= ['incoming' => 0.0, 'outgoing' => 0.0];
            $methods[$row->method] ??= ['incoming' => 0.0, 'outgoing' => 0.0];
            $categories[$row->category][$side] += $amount;
            $methods[$row->method][$side] += $amount;

            if ($side === 'incoming') {
                $incoming += $amount;
            } else {
                $outgoing += $amount;
            }
        }

        foreach ($partnerRows as $row) {
            $category = 'partner_'.$row->kind;
            $categories[$category] ??= ['incoming' => 0.0, 'outgoing' => 0.0];
            $methods[$row->method] ??= ['incoming' => 0.0, 'outgoing' => 0.0];
            foreach (['incoming', 'outgoing'] as $side) {
                $categories[$category][$side] += (float) $row->{$side};
                $methods[$row->method][$side] += (float) $row->{$side};
            }
            $incoming += (float) $row->incoming;
            $outgoing += (float) $row->outgoing;
        }

        foreach ($savingsRows as $row) {
            $category = 'savings_'.$row->kind;
            $categories[$category] ??= ['incoming' => 0.0, 'outgoing' => 0.0];
            $methods[$row->method] ??= ['incoming' => 0.0, 'outgoing' => 0.0];
            foreach (['incoming', 'outgoing'] as $side) {
                $categories[$category][$side] += (float) $row->{$side};
                $methods[$row->method][$side] += (float) $row->{$side};
            }
            $incoming += (float) $row->incoming;
            $outgoing += (float) $row->outgoing;
        }

        if ($staffPaid != 0.0) {
            $categories['staff_disbursement'] = ['incoming' => 0.0, 'outgoing' => $staffPaid];
            $methods['staff_unspecified'] = ['incoming' => 0.0, 'outgoing' => $staffPaid];
            $outgoing += $staffPaid;
        }

        // Current cheque status is available, but no historical clearing-date ledger is assumed.
        $pending = (clone $movements)->where('method', 'check')->where('check_status', 'pending')
            ->selectRaw('direction, sum(amount) as amount')->groupBy('direction')->pluck('amount', 'direction');

        $startBalance = $before - $staffBefore + $partnerBefore + $savingsBefore + ($openingDate && $openingDate < $start ? $openingAmount : 0);
        $openingInPeriod = $openingDate && $openingDate >= $start && $openingDate <= $end ? $openingAmount : 0;
        $list = static function (array $groups): array {
            ksort($groups);

            return array_map(static fn ($key, $row) => ['key' => $key, 'incoming' => round($row['incoming'], 2), 'outgoing' => round($row['outgoing'], 2), 'net' => round($row['incoming'] - $row['outgoing'], 2)], array_keys($groups), array_values($groups));
        };

        return [
            'from' => $start, 'to' => $end, 'currency' => $currency,
            'opening_date' => $openingDate, 'opening_in_period' => round($openingInPeriod, 2),
            'opening' => round($startBalance, 2),
            'incoming' => round($incoming, 2), 'outgoing' => round($outgoing, 2),
            'net' => round($incoming - $outgoing, 2),
            'closing' => round($startBalance + $openingInPeriod + $incoming - $outgoing, 2),
            'staff_paid' => round($staffPaid, 2),
            'pending_in' => round((float) ($pending['incoming'] ?? 0), 2),
            'pending_out' => round((float) ($pending['outgoing'] ?? 0), 2),
            'categories' => $list($categories), 'methods' => $list($methods),
        ];
    }
}
