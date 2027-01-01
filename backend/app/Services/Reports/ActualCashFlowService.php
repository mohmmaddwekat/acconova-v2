<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ActualCashFlowService
{
    private function date(mixed $value): string
    {
        return substr((string) $value, 0, 10);
    }

    private function classification(string $category, string $direction): string
    {
        if (($category === 'asset_purchase' && $direction === 'outgoing') || ($category === 'asset_sale' && $direction === 'incoming')) {
            return 'investing';
        }
        if (in_array($category, ['loan', 'capital'], true)) {
            return 'financing';
        }
        if (($category === 'customer_receipt' && $direction === 'incoming') ||
            ($direction === 'outgoing' && in_array($category, ['raw_material', 'goods_for_resale', 'packaging', 'operating_expense', 'rent', 'utilities', 'shipping_customs', 'maintenance', 'marketing', 'tax_payment', 'government_fee'], true))) {
            return 'operating';
        }

        return 'unclassified';
    }

    /** One movement contributes at most once. The evidence reflects the current state, not an immutable historical snapshot. */
    public function rows(int $organization, array $filters): iterable
    {
        $from = $filters['from'];
        $to = $filters['to'];
        $upper = CarbonImmutable::parse($to)->addDay()->toDateString();
        $inPeriod = fn ($date) => $this->date($date) >= $from && $this->date($date) <= $to;
        $linked = [];
        foreach (DB::table('cash_movements')->where('organization_id', $organization)->where('status', 'posted')
            ->whereNull('reversal_of_id')->where('method', 'check')->where('direction', 'outgoing')->select('id', 'method_details')->cursor() as $payment) {
            $details = json_decode((string) $payment->method_details, true);
            if ((int) ($details['endorsed_movement_id'] ?? 0) > 0) {
                $linked[$payment->id] = true;
                $linked[(int) $details['endorsed_movement_id']] = true;
            }
        }

        // A one-sided legacy pair is unresolved. Exclude both IDs conservatively rather than counting the cash leg.
        foreach (DB::table('cash_settlement_confirmations')->where('organization_id', $organization)
            ->whereNull('voided_at')->whereNotNull('paired_movement_id')->select('cash_movement_id', 'paired_movement_id')->cursor() as $pair) {
            $linked[$pair->cash_movement_id] = true;
            $linked[$pair->paired_movement_id] = true;
        }

        $query = DB::table('cash_movements as m')->where('m.organization_id', $organization)
            ->where('m.status', 'posted')->whereNull('m.reversal_of_id')
            ->whereIn('m.direction', ['incoming', 'outgoing'])
            ->when($filters['currency'] ?? null, fn ($q, $currency) => $q->where('m.currency', $currency))
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('m.category', $category))
            ->when($filters['branch'] ?? null, fn ($q, $branch) => $q->where('m.branch_label', $branch))
            ->where(function ($q) use ($from, $upper, $organization): void {
                $q->where('m.movement_date', '>=', $from)->where('m.movement_date', '<', $upper)
                    ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('cash_settlement_confirmations as c')
                        ->where('c.organization_id', $organization)->whereColumn('c.cash_movement_id', 'm.id')
                        ->whereNull('c.voided_at')->where('c.settled_on', '>=', $from)->where('c.settled_on', '<', $upper))
                    ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('bank_statement_lines as b')
                        ->where('b.organization_id', $organization)->whereColumn('b.matched_cash_movement_id', 'm.id')
                        ->where('b.status', 'matched')->where('b.transaction_date', '>=', $from)->where('b.transaction_date', '<', $upper));
            })->select('m.id', 'm.number', 'm.direction', 'm.currency', 'm.amount', 'm.category', 'm.method', 'm.check_status', 'm.movement_date', 'm.branch_label');

        foreach ($query->lazyById(300, 'm.id', 'id')->chunk(300) as $chunk) {
            $ids = $chunk->pluck('id')->all();
            $marks = DB::table('cash_settlement_confirmations')->where('organization_id', $organization)
                ->whereIn('cash_movement_id', $ids)->whereNull('voided_at')->get()->groupBy('cash_movement_id');
            $banks = DB::table('bank_statement_lines')->where('organization_id', $organization)
                ->whereIn('matched_cash_movement_id', $ids)->where('status', 'matched')->get()->groupBy('matched_cash_movement_id');
            foreach ($chunk as $row) {
                $confirmations = $marks->get($row->id, collect());
                $matches = $banks->get($row->id, collect());
                $mark = $confirmations->first();
                $bank = $matches->first();
                $date = $this->date($row->movement_date);
                $settled = $mark ? $this->date($mark->settled_on) : null;
                $bankDate = $bank ? $this->date($bank->transaction_date) : null;
                $evidence = null;
                $reason = null;
                $channel = null;
                $signed = (float) $row->amount * ($row->direction === 'incoming' ? 1 : -1);
                if (isset($linked[$row->id]) || $mark?->paired_movement_id) {
                    $reason = 'noncash_link';
                } elseif ($row->method === 'check' && $row->check_status !== 'cleared') {
                    $reason = 'uncleared_check';
                } elseif ($confirmations->count() > 1 || $matches->count() > 1 ||
                    ($bank && ($bank->currency !== $row->currency || abs((float) $bank->amount - $signed) > 0.00005)) ||
                    ($mark && ($settled < $date || ! in_array($mark->destination, ['cash', 'bank', 'noncash'], true))) ||
                    ($mark && $bank && ($mark->destination !== 'bank' || $settled !== $bankDate)) ||
                    ($row->method === 'cash' && ($mark || $bank))) {
                    $reason = 'conflicting_evidence';
                } elseif ($row->method === 'cash') {
                    $channel = 'cash';
                    $evidence = 'recorded_cash';
                } elseif ($mark?->destination === 'noncash') {
                    $reason = 'noncash_settlement';
                } elseif ($bank) {
                    $channel = 'bank';
                    $evidence = $mark ? 'matched_and_confirmed' : 'matched_bank';
                    $date = $bankDate;
                } elseif ($mark && in_array($mark->destination, ['cash', 'bank'], true) && in_array($row->method, ['check', 'other'], true)) {
                    $channel = $mark->destination;
                    $evidence = 'confirmed_settlement';
                    $date = $settled;
                } else {
                    $reason = 'unverified';
                }
                if ($evidence && ! $inPeriod($date)) {
                    continue;
                }
                if (! $evidence) {
                    // Show unresolved evidence in the selected period even when its voucher is older.
                    $dates = [$date, ...$confirmations->pluck('settled_on')->all(), ...$matches->pluck('transaction_date')->all()];
                    $periodDates = array_values(array_filter($dates, $inPeriod));
                    if ($periodDates === []) {
                        continue;
                    }
                    sort($periodDates);
                    $date = $this->date($periodDates[0]);
                }

                yield [
                    'id' => (int) $row->id, 'number' => $row->number, 'date' => $date, 'voucher_date' => $this->date($row->movement_date),
                    'currency' => $row->currency, 'amount' => (float) $row->amount, 'direction' => $row->direction,
                    'branch' => $row->branch_label, 'category' => $row->category, 'class' => $this->classification($row->category, $row->direction),
                    'method' => $row->method, 'channel' => $channel, 'evidence' => $evidence, 'excluded_reason' => $reason,
                    'bank_date' => $bankDate, 'settled_on' => $settled,
                ];
            }
        }
    }

    public function summarize(int $organization, array $filters, bool $includeRows = true): array
    {
        $groups = $excluded = $rows = [];
        $rowCount = 0;
        $offset = ((int) ($filters['page'] ?? 1) - 1) * 500;
        $categories = [];
        foreach ($this->rows($organization, $filters) as $row) {
            $rowCount++;
            if ($includeRows && $rowCount > $offset && count($rows) < 500) {
                $rows[] = $row;
            }
            $currency = $row['currency'];
            if ($row['evidence']) {
                $bucket = $currency.'|'.$row['category'];
                $categories[$bucket] ??= ['currency' => $currency, 'category' => $row['category'], 'incoming' => 0.0, 'outgoing' => 0.0, 'count' => 0];
                $categories[$bucket][$row['direction']] = round($categories[$bucket][$row['direction']] + $row['amount'], 4);
                $categories[$bucket]['count']++;
                $key = $currency.'|'.$row['class'].'|'.$row['channel'];
                $groups[$key] ??= ['currency' => $currency, 'class' => $row['class'], 'channel' => $row['channel'], 'incoming' => 0.0, 'outgoing' => 0.0, 'count' => 0];
                $groups[$key][$row['direction']] += $row['amount'];
                $groups[$key]['count']++;
            } else {
                $key = $currency.'|'.$row['excluded_reason'].'|'.$row['direction'];
                $excluded[$key] ??= ['currency' => $currency, 'reason' => $row['excluded_reason'], 'direction' => $row['direction'], 'amount' => 0.0, 'count' => 0];
                $excluded[$key]['amount'] += $row['amount'];
                $excluded[$key]['count']++;
            }
        }
        ksort($groups);
        ksort($excluded);
        $totals = [];
        foreach ($groups as &$group) {
            $group['incoming'] = round($group['incoming'], 4);
            $group['outgoing'] = round($group['outgoing'], 4);
            $group['net'] = round($group['incoming'] - $group['outgoing'], 4);
            $currency = $group['currency'];
            $totals[$currency] ??= ['currency' => $currency, 'incoming' => 0.0, 'outgoing' => 0.0, 'net' => 0.0];
            foreach (['incoming', 'outgoing', 'net'] as $key) {
                $totals[$currency][$key] = round($totals[$currency][$key] + $group[$key], 4);
            }
        }
        unset($group);
        foreach ($excluded as &$group) {
            $group['amount'] = round($group['amount'], 4);
        }
        unset($group);
        // Unmatched/ignored or invalid-source bank entries are not added to recorded cash. No branch attribution exists on imported lines.
        $bankIssues = DB::table('bank_statement_lines as b')->where('b.organization_id', $organization)
            ->where('b.transaction_date', '>=', $filters['from'])->where('b.transaction_date', '<', CarbonImmutable::parse($filters['to'])->addDay()->toDateString())
            ->when($filters['currency'] ?? null, fn ($q, $currency) => $q->where('b.currency', $currency))
            ->where(function ($q) use ($organization): void {
                $q->whereIn('b.status', ['unmatched', 'ignored'])->orWhere(function ($q) use ($organization): void {
                    $q->where('b.status', 'matched')->whereNotExists(fn ($s) => $s->selectRaw('1')->from('cash_movements as m')
                        ->where('m.organization_id', $organization)->whereColumn('m.id', 'b.matched_cash_movement_id')
                        ->where('m.status', 'posted')->whereNull('m.reversal_of_id'));
                });
            })->selectRaw('b.currency, b.status, COUNT(*) as count')
            ->selectRaw('SUM(CASE WHEN b.amount > 0 THEN b.amount ELSE 0 END) as incoming')
            ->selectRaw('SUM(CASE WHEN b.amount < 0 THEN -b.amount ELSE 0 END) as outgoing')
            ->groupBy('b.currency', 'b.status')->orderBy('b.currency')->orderBy('b.status')->get();

        usort($categories, fn ($a, $b) => [$a['currency'], -$a['outgoing']] <=> [$b['currency'], -$b['outgoing']]);

        return ['categories' => $categories, 'as_of' => now()->toDateTimeString(), 'totals' => array_values($totals), 'groups' => array_values($groups), 'excluded' => array_values($excluded),
            'bank_issues' => $bankIssues, 'rows' => $rows, 'row_count' => $rowCount, 'truncated' => $includeRows && $rowCount > count($rows),
            'currencies' => $includeRows ? DB::table('cash_movements')->where('organization_id', $organization)->distinct()->pluck('currency')
                ->merge(DB::table('bank_statement_lines')->where('organization_id', $organization)->distinct()->pluck('currency'))->unique()->sort()->values() : [],
            'branches' => $includeRows ? DB::table('cash_movements')->where('organization_id', $organization)->whereNotNull('branch_label')->distinct()->orderBy('branch_label')->limit(500)->pluck('branch_label') : []];
    }
}
