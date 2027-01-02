<?php

namespace App\Services\Reports;

use App\Services\Finance\PartnerCashEntries;
use App\Services\Finance\SavingsCashEntries;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only checks against the same posted movements used by the cash box.
 * Candidates are clues, never proof of a missing or duplicated payment.
 */
class CashBoxAuditService
{
    public function __construct(private readonly TenantContext $tenant, private readonly CashBoxReportService $cash) {}

    public function forRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $summary = $this->cash->forRange($from, $to);
        $organization = $this->tenant->id();
        $currency = $summary['currency'];
        $start = $summary['opening_date'] && $summary['opening_date'] > $summary['from'] ? $summary['opening_date'] : $summary['from'];
        $end = $summary['to'];

        $cash = DB::table('cash_movements')
            ->where('organization_id', $organization)
            ->where('currency', $currency)
            ->whereNull('reversal_of_id')
            ->whereDate('movement_date', '>=', $start)
            ->whereDate('movement_date', '<=', $end);
        $posted = (clone $cash)->where('status', 'posted');
        $settled = RecordedSettlementScope::apply(clone $posted);
        $staff = DB::table('staff_entries as s')
            ->join('staff_members as m', 'm.id', '=', 's.staff_member_id')
            ->where('s.organization_id', $organization)
            ->where('m.organization_id', $organization)
            ->where('m.currency', $currency)
            ->whereNull('s.deleted_at')
            ->whereIn('s.kind', ['payment', 'advance'])
            ->whereDate('s.occurred_on', '>=', $start)
            ->whereDate('s.occurred_on', '<=', $end);
        $partners = PartnerCashEntries::query((int) $organization, $currency)
            ->join('finance_partners as fp', fn ($join) => $join->on('fp.id', '=', 'pe.partner_id')->on('fp.organization_id', '=', 'pe.organization_id'))
            ->whereDate('pe.occurred_on', '>=', $start)
            ->whereDate('pe.occurred_on', '<=', $end);

        $cashMonths = (clone $settled)
            ->selectRaw("substr(movement_date, 1, 7) as month, sum(case when direction = 'incoming' then amount else 0 end) as incoming, sum(case when direction = 'outgoing' then amount else 0 end) as outgoing")
            ->groupBy('month')->get()->keyBy('month');
        $otherMonths = (clone $settled)->where('method', 'other')
            ->selectRaw("substr(movement_date, 1, 7) as month, sum(case when direction = 'incoming' then amount else 0 end) as incoming, sum(case when direction = 'outgoing' then amount else 0 end) as outgoing")
            ->groupBy('month')->get()->keyBy('month');
        $otherEffect = (float) $summary['other_bridge']['opening_effect'];
        $staffMonths = (clone $staff)->selectRaw('substr(s.occurred_on, 1, 7) as month, -sum(s.amount) as outgoing')
            ->groupBy('month')->get()->keyBy('month');
        $partnerMonths = (clone $partners)
            ->selectRaw('substr(pe.occurred_on, 1, 7) as month, sum('.PartnerCashEntries::incomingSql().') as incoming, sum('.PartnerCashEntries::outgoingSql().') as outgoing')
            ->groupBy('month')->get()->keyBy('month');

        $savingsMonths = SavingsCashEntries::query((int) $organization, $currency)
            ->whereDate('se.occurred_on', '>=', $start)->whereDate('se.occurred_on', '<=', $end)
            ->selectRaw('substr(se.occurred_on, 1, 7) as month, sum('.SavingsCashEntries::incomingSql().') as incoming, sum('.SavingsCashEntries::outgoingSql().') as outgoing')
            ->groupBy('month')->get()->keyBy('month');

        $balance = (float) $summary['opening'];
        $months = [];
        $firstNegative = null;
        $openingMonth = $summary['opening_date'] ? substr($summary['opening_date'], 0, 7) : null;
        for ($month = $from->startOfMonth(); $month->lte($to); $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $c = $cashMonths->get($key);
            $s = (float) ($staffMonths->get($key)->outgoing ?? 0);
            $p = $partnerMonths->get($key);
            $partnerIn = (float) ($p->incoming ?? 0);
            $partnerOut = (float) ($p->outgoing ?? 0);
            $savings = $savingsMonths->get($key);
            $savingsIn = (float) ($savings->incoming ?? 0);
            $savingsOut = (float) ($savings->outgoing ?? 0);
            $incoming = (float) ($c->incoming ?? 0) + $partnerIn + $savingsIn;
            $outgoing = (float) ($c->outgoing ?? 0) + $s + $partnerOut + $savingsOut;
            $net = $incoming - $outgoing;
            $initial = $key === $openingMonth ? (float) $summary['opening_in_period'] : 0.0;
            $opening = $balance;
            $balance += $initial + $net;
            if ($balance < -0.005 && $firstNegative === null) {
                $firstNegative = $key;
            }
            $otherMonth = $otherMonths->get($key);
            $otherIn = (float) ($otherMonth->incoming ?? 0);
            $otherOut = (float) ($otherMonth->outgoing ?? 0);
            $otherEffect += $otherIn - $otherOut;
            $months[] = [
                'other_in' => round($otherIn, 2),
                'other_out' => round($otherOut, 2),
                'other_net' => round($otherIn - $otherOut, 2),
                'closing_without_other' => round($balance - $otherEffect, 2),
                'month' => $key,
                'from' => max($month->toDateString(), $summary['from']),
                'to' => min($month->endOfMonth()->toDateString(), $end),
                'opening' => round($opening, 2),
                'initial' => round($initial, 2),
                'incoming' => round($incoming, 2),
                'outgoing' => round($outgoing, 2),
                'staff' => round($s, 2),
                'partner_out' => round($partnerOut, 2),
                'savings_in' => round($savingsIn, 2),
                'savings_out' => round($savingsOut, 2),
                'net' => round($net, 2),
                'closing' => round($balance, 2),
            ];
        }

        // Same-day equal movements for the same party and payment method. Different legitimate
        // payments can match; the original records must be checked before any correction.
        $duplicates = (clone $settled)
            ->whereNotNull('party_id')
            ->selectRaw('date(movement_date) as day, party_id, direction, category, method, amount, count(*) as matches')
            ->groupBy('day', 'party_id', 'direction', 'category', 'method', 'amount')
            ->havingRaw('count(*) > 1');
        $duplicateCount = DB::query()->fromSub(clone $duplicates, 'duplicate_groups')->count();
        $groups = $duplicates->orderByDesc('amount')->orderByDesc('day')->limit(100)->get();
        $names = DB::table('parties')->where('organization_id', $organization)
            ->whereIn('id', $groups->pluck('party_id')->unique())
            ->get(['id', 'name', 'company_name'])->keyBy('id');
        $duplicateRows = $groups->map(function ($group) use ($settled, $names): array {
            $records = (clone $settled)->whereDate('movement_date', $group->day)
                ->where('party_id', $group->party_id)->where('direction', $group->direction)
                ->where('category', $group->category)->where('method', $group->method)
                ->where('amount', $group->amount)->orderBy('id')->limit(20)->get(['id', 'number', 'notes']);
            $party = $names->get($group->party_id);

            return [
                'date' => $group->day,
                'party' => ($party->company_name ?? null) ?: ($party->name ?? '#'.$group->party_id),
                'direction' => $group->direction,
                'category' => $group->category,
                'method' => $group->method,
                'amount' => (float) $group->amount,
                'count' => (int) $group->matches,
                'records' => $records,
            ];
        })->all();

        // Cross-module candidates require both the date/amount and the person's name in
        // an expense note or item. Never assume equal amounts alone are duplicate payments.
        $people = [];
        foreach ((clone $staff)->selectRaw("date(s.occurred_on) as day, -s.amount as amount, s.id, m.name, 'staff' as source")->cursor() as $row) {
            $people[$this->matchKey($row->day, (float) $row->amount)][] = $row;
        }
        foreach ((clone $partners)->whereIn('pe.kind', PartnerCashEntries::OUTGOING)
            ->selectRaw("date(pe.occurred_on) as day, pe.amount, pe.id, fp.name, 'partner' as source")->cursor() as $row) {
            $people[$this->matchKey($row->day, (float) $row->amount)][] = $row;
        }
        $cross = [];
        $crossCount = 0;
        foreach ((clone $settled)->where('direction', 'outgoing')
            ->whereIn('category', ['operating_expense', 'other_expense', 'other', 'utilities'])
            ->selectRaw('id, number, date(movement_date) as day, amount, notes, cost_center')->orderByDesc('movement_date')->cursor() as $row) {
            foreach ($people[$this->matchKey($row->day, (float) $row->amount)] ?? [] as $person) {
                $name = trim((string) $person->name);
                if (mb_strlen($name) < 3 || mb_stripos((string) $row->notes.' '.(string) $row->cost_center, $name) === false) {
                    continue;
                }
                $crossCount++;
                if (count($cross) < 100) {
                    $cross[] = [
                        'date' => $row->day, 'amount' => (float) $row->amount, 'id' => (int) $row->id,
                        'number' => $row->number, 'notes' => $row->notes, 'person' => $name,
                        'source' => $person->source, 'source_id' => (int) $person->id,
                    ];
                }
            }
        }

        $drafts = (clone $cash)->where('status', 'draft')
            ->selectRaw('direction, count(*) as count, sum(amount) as amount')->groupBy('direction')->get();
        $otherCurrencies = DB::table('cash_movements')
            ->where('organization_id', $organization)->where('currency', '!=', $currency)
            ->where('status', 'posted')->whereNull('reversal_of_id')
            ->whereDate('movement_date', '>=', $start)->whereDate('movement_date', '<=', $end)
            ->selectRaw('currency, direction, count(*) as count, sum(amount) as amount')->groupBy('currency', 'direction')->get();

        return [
            'from' => $summary['from'], 'to' => $end, 'currency' => $currency,
            'opening' => $summary['opening'], 'closing' => $summary['closing'],
            'net' => $summary['net'], 'opening_date' => $summary['opening_date'],
            'monthly_difference' => round($balance - $summary['closing'], 2),
            'first_negative_month' => $firstNegative,
            'months' => $months,
            'other_bridge' => $summary['other_bridge'],
            'duplicate_count' => $duplicateCount, 'duplicates' => $duplicateRows,
            'cross_count' => $crossCount, 'cross' => $cross,
            'drafts' => $drafts, 'other_currencies' => $otherCurrencies,
            'pending_in' => $summary['pending_in'], 'pending_out' => $summary['pending_out'],
            'cheques' => app(ChequeCashAuditService::class)->forRange((int) $organization, $currency, $start, $end),
        ];
    }

    private function matchKey(string $day, float $amount): string
    {
        return $day.'|'.number_format($amount, 4, '.', '');
    }
}
