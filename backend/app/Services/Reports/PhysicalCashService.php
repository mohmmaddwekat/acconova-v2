<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PhysicalCashService
{
    private function movements(int $organization, string $currency)
    {
        return DB::table('cash_movements')->where('organization_id', $organization)
            ->where('currency', $currency)->where('status', 'posted')->whereNull('reversal_of_id')
            ->whereIn('method', ['check', 'other', 'cash']);
    }

    private function records(int $organization, string $currency)
    {
        return $this->movements($organization, $currency)->get([
            'id', 'number', 'direction', 'method', 'amount', 'movement_date', 'check_status', 'method_details', 'reference', 'notes', 'category',
        ]);
    }

    private function linked($records): array
    {
        $linked = [];
        foreach ($records as $row) {
            if ($row->method !== 'check' || $row->direction !== 'outgoing') {
                continue;
            }
            $details = json_decode((string) $row->method_details, true);
            $receipt = (int) ($details['endorsed_movement_id'] ?? 0);
            if ($receipt > 0) {
                $linked[(int) $row->id] = true;
                $linked[$receipt] = true;
            }
        }

        return $linked;
    }

    public function forRange(int $organization, string $currency, string $from, string $to, ?string $openingDate, array $methods): array
    {
        $start = max($from, $openingDate ?? $from);
        $records = $this->records($organization, $currency);
        $linked = $this->linked($records);
        $marks = DB::table('cash_settlement_confirmations')->where('organization_id', $organization)
            ->whereNull('voided_at')->orderBy('id')->get()->keyBy('cash_movement_id');
        $cash = collect($methods)->firstWhere('key', 'cash') ?? ['incoming' => 0, 'outgoing' => 0];
        $staff = collect($methods)->firstWhere('key', 'staff_unspecified')['outgoing'] ?? 0;
        $confirmedIn = $confirmedOut = $linkedIn = $linkedOut = $returnedIn = $returnedOut = 0.0;
        $unreviewedIn = $unreviewedOut = $excludedCash = 0.0;
        $pairs = [];
        $pairCount = 0;
        $byId = $records->keyBy('id');
        $payments = $records->where('direction', 'outgoing')->where('category', 'supplier_payment')->groupBy(fn ($r) => number_format((float) $r->amount, 4, '.', ''));
        $rows = [];
        $otherReview = [];
        $count = $unclassifiedCount = 0;
        foreach ($records as $row) {
            $date = substr((string) $row->movement_date, 0, 10);
            $inPeriod = $date >= $start && $date <= $to;
            $mark = $marks->get($row->id);
            $markDate = $mark ? substr((string) $mark->settled_on, 0, 10) : null;
            $markInPeriod = $markDate && $markDate >= $start && $markDate <= $to;
            $amount = (float) $row->amount;
            $incoming = $row->direction === 'incoming';
            $isLinked = isset($linked[$row->id]);
            // A confirmed pair is valid only while both original posted movements still exist.
            $paired = $mark?->paired_movement_id ? $byId->get($mark->paired_movement_id) : null;
            $pairValid = $paired && (int) ($marks->get($paired->id)?->paired_movement_id ?? 0) === (int) $row->id;
            if ($row->method === 'cash') {
                if ($inPeriod && ! $incoming && $pairValid) {
                    $excludedCash += $amount;
                }

                continue;
            }
            if ($pairValid) {
                $isLinked = true;
            }
            if ($inPeriod && $incoming && ! $isLinked && $this->canPairMark($mark) && $row->category === 'customer_receipt' && ($row->method === 'other' || ! in_array($row->check_status, ['bounced', 'cancelled'], true))) {
                $matches = [];
                foreach ($payments->get(number_format($amount, 4, '.', ''), collect()) as $payment) {
                    $paymentDate = substr((string) $payment->movement_date, 0, 10);
                    if ($paymentDate < $date || $paymentDate > $to || isset($linked[$payment->id]) || ! $this->canPairMark($marks->get($payment->id)) || in_array($payment->check_status, ['bounced', 'cancelled'], true)) {
                        continue;
                    }
                    $matches[] = ['id' => (int) $payment->id, 'number' => $payment->number, 'date' => $paymentDate, 'method' => $payment->method];
                    if (count($matches) >= 5) {
                        break;
                    }
                }
                if ($matches !== []) {
                    $pairCount++;
                    if (count($pairs) < 100) {
                        $pairs[] = ['receipt_id' => (int) $row->id, 'number' => $row->number, 'date' => $date, 'amount' => $amount, 'method' => $row->method, 'payments' => $matches];
                    }
                }
            }
            $returned = $row->method === 'check' && in_array($row->check_status, ['bounced', 'cancelled'], true);
            $eligible = ! $isLinked && ($row->method === 'other' || $row->check_status === 'cleared');
            if ($eligible && $mark && $mark->destination === 'cash' && $markInPeriod) {
                if ($incoming) {
                    $confirmedIn += $amount;
                } else {
                    $confirmedOut += $amount;
                }
            }
            if ($inPeriod && $row->method === 'other' && $eligible && ! $mark) {
                $otherReview[] = $row;
            }
            if ($inPeriod) {
                if ($isLinked) {
                    if ($incoming) {
                        $linkedIn += $amount;
                    } else {
                        $linkedOut += $amount;
                    }
                }
                if ($returned) {
                    if ($incoming) {
                        $returnedIn += $amount;
                    } else {
                        $returnedOut += $amount;
                    }
                }
                if ($eligible && ! $mark) {
                    if ($incoming) {
                        $unreviewedIn += $amount;
                    } else {
                        $unreviewedOut += $amount;
                    }
                }
            }
            if (($inPeriod || $markInPeriod || ($eligible && ! $mark && $date < $start)) && ($eligible || $mark)) {
                $count++;
                if ($eligible && ! $mark) {
                    $unclassifiedCount++;
                }
                $rows[] = [
                    'id' => (int) $row->id, 'number' => $row->number, 'direction' => $row->direction,
                    'method' => $row->method, 'date' => $date, 'amount' => $amount, 'status' => $row->check_status,
                    'eligible' => $eligible, 'linked' => $isLinked, 'reference' => $row->reference, 'notes' => $row->notes,
                    'destination' => $mark?->destination, 'settled_on' => $markDate,
                ];
            }
        }
        usort($rows, fn ($a, $b) => [$a['destination'] !== null, -$a['amount'], -$a['id']] <=> [$b['destination'] !== null, -$b['amount'], -$b['id']]);
        $incoming = (float) $cash['incoming'] + $confirmedIn;
        $outgoing = (float) $cash['outgoing'] + $confirmedOut - $excludedCash;

        return [
            'other_review' => $this->otherReviewSummary($otherReview, $start, $to),
            'pair_count' => $pairCount, 'pairs' => $pairs, 'excluded_cash_out' => round($excludedCash, 2),
            'incoming' => round($incoming, 2), 'outgoing' => round($outgoing, 2), 'net' => round($incoming - $outgoing, 2),
            'staff_unspecified' => round((float) $staff, 2), 'net_if_staff_cash' => round($incoming - $outgoing - $staff, 2),
            'confirmed_in' => round($confirmedIn, 2), 'confirmed_out' => round($confirmedOut, 2),
            'endorsed_in' => round($linkedIn, 2), 'endorsed_out' => round($linkedOut, 2),
            'returned_in' => round($returnedIn, 2), 'returned_out' => round($returnedOut, 2),
            'unreviewed_in' => round($unreviewedIn, 2), 'unreviewed_out' => round($unreviewedOut, 2),
            'review_count' => $unclassifiedCount, 'review_total' => $count, 'review_rows' => array_slice($rows, 0, 100),
        ];
    }

    private function canPairMark(?object $mark): bool
    {
        return ! $mark || ($mark->destination === 'noncash' && ! $mark->paired_movement_id);
    }

    private function otherReviewSummary(array $rows, string $from, string $to): array
    {
        usort($rows, fn ($a, $b): int => $a->id <=> $b->id);
        $incoming = $outgoing = 0.0;
        $identities = [];
        foreach ($rows as $row) {
            if ($row->direction === 'incoming') {
                $incoming += (float) $row->amount;
            } else {
                $outgoing += (float) $row->amount;
            }
            $identities[] = [$row->id, $row->direction, (string) $row->amount, (string) $row->movement_date, $row->reference, $row->notes];
        }

        return [
            'from' => $from, 'to' => $to, 'count' => count($rows),
            'incoming' => round($incoming, 2), 'outgoing' => round($outgoing, 2),
            'fingerprint' => hash('sha256', json_encode($identities, JSON_THROW_ON_ERROR)),
        ];
    }

    /** Classify only explicitly reviewed legacy Other entries; never change the payment, party or journal. */
    public function confirmOtherBatch(int $organization, string $currency, string $from, string $to, string $fingerprint, int $actor, string $notes): int
    {
        return DB::transaction(function () use ($organization, $currency, $from, $to, $fingerprint, $actor, $notes): int {
            DB::table('organizations')->where('id', $organization)->lockForUpdate()->first();
            $records = $this->records($organization, $currency);
            $linked = $this->linked($records);
            $marked = DB::table('cash_settlement_confirmations')->where('organization_id', $organization)
                ->whereNull('voided_at')->pluck('cash_movement_id')->flip();
            $rows = $this->movements($organization, $currency)->where('method', 'other')
                ->whereDate('movement_date', '>=', $from)->whereDate('movement_date', '<=', $to)
                ->lockForUpdate()->get()->filter(fn ($row): bool => ! isset($linked[$row->id]) && ! $marked->has($row->id))->all();
            $summary = $this->otherReviewSummary($rows, $from, $to);
            if ($summary['count'] === 0 || ! hash_equals($summary['fingerprint'], $fingerprint)) {
                throw ValidationException::withMessages(['fingerprint' => ['تغيرت السندات منذ المعاينة؛ أعد تحميل التقرير.']]);
            }
            foreach ($rows as $row) {
                DB::table('cash_settlement_confirmations')->insert([
                    'organization_id' => $organization, 'cash_movement_id' => $row->id,
                    'destination' => 'noncash', 'settled_on' => substr((string) $row->movement_date, 0, 10),
                    'notes' => $notes, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return count($rows);
        }, 3);
    }

    public function confirmPair(int $organization, string $currency, int $receiptId, int $paymentId, int $actor): void
    {
        DB::transaction(function () use ($organization, $currency, $receiptId, $paymentId, $actor): void {
            DB::table('organizations')->where('id', $organization)->lockForUpdate()->first();
            $receipt = $this->movements($organization, $currency)->where('id', $receiptId)->where('direction', 'incoming')->where('category', 'customer_receipt')->whereIn('method', ['check', 'other'])->lockForUpdate()->first();
            $payment = $this->movements($organization, $currency)->where('id', $paymentId)->where('direction', 'outgoing')->where('category', 'supplier_payment')->lockForUpdate()->first();
            if (! $receipt || ! $payment || abs((float) $receipt->amount - (float) $payment->amount) > 0.00005 || $payment->movement_date < $receipt->movement_date || in_array($receipt->check_status, ['bounced', 'cancelled'], true) || in_array($payment->check_status, ['bounced', 'cancelled'], true)) {
                throw ValidationException::withMessages(['pair' => ['السندان غير متطابقين أو أحدهما مرتجع.']]);
            }

            $linked = $this->linked($this->records($organization, $currency));
            $existing = DB::table('cash_settlement_confirmations')->where('organization_id', $organization)
                ->whereIn('cash_movement_id', [$receiptId, $paymentId])->whereNull('voided_at');
            if (isset($linked[$receiptId]) || isset($linked[$paymentId]) || (clone $existing)->get()->contains(fn ($mark): bool => ! $this->canPairMark($mark))) {
                throw ValidationException::withMessages(['pair' => ['أحد السندين مرتبط أو مصنف مسبقاً.']]);
            }

            $existing->update(['voided_at' => now(), 'voided_by' => $actor, 'updated_at' => now()]);
            foreach ([[$receipt, $paymentId], [$payment, $receiptId]] as [$row, $other]) {
                DB::table('cash_settlement_confirmations')->insert([
                    'organization_id' => $organization, 'cash_movement_id' => $row->id, 'paired_movement_id' => $other,
                    'destination' => 'noncash', 'settled_on' => substr((string) $row->movement_date, 0, 10),
                    'created_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }, 3);
    }

    public function confirm(int $organization, string $currency, int $movement, array $data, int $actor): void
    {
        DB::transaction(function () use ($organization, $currency, $movement, $data, $actor): void {
            DB::table('organizations')->where('id', $organization)->lockForUpdate()->first();
            $row = $this->movements($organization, $currency)->where('id', $movement)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['movement' => ['الحركة غير متاحة للمراجعة.']]);
            }
            $old = DB::table('cash_settlement_confirmations')->where('organization_id', $organization)->where('cash_movement_id', $movement)->whereNull('voided_at')->first();
            if ($old?->paired_movement_id) {
                if ($data['destination'] !== 'unclassified') {
                    throw ValidationException::withMessages(['movement' => ['ألغ الربط السابق قبل تغيير التصنيف.']]);
                }
                DB::table('cash_settlement_confirmations')->where('organization_id', $organization)
                    ->whereIn('cash_movement_id', [$movement, $old->paired_movement_id])
                    ->whereNull('voided_at')->update(['voided_at' => now(), 'voided_by' => $actor, 'updated_at' => now()]);

                return;
            }

            if ($row->method === 'cash') {
                throw ValidationException::withMessages(['movement' => ['السند النقدي لا يستبعد إلا بربط شيك مؤكد.']]);
            }

            if ($data['destination'] !== 'unclassified') {
                $linked = $this->linked($this->records($organization, $currency));
                if (isset($linked[$movement]) || ($row->method === 'check' && $row->check_status !== 'cleared')) {
                    throw ValidationException::withMessages(['movement' => ['الشيك المجيّر أو غير المصروف لا يدخل النقد الفعلي.']]);
                }
                if ($data['settled_on'] < substr((string) $row->movement_date, 0, 10)) {
                    throw ValidationException::withMessages(['settled_on' => ['تاريخ التحصيل لا يسبق تاريخ السند.']]);
                }
            }
            DB::table('cash_settlement_confirmations')->where('organization_id', $organization)->where('cash_movement_id', $movement)
                ->whereNull('voided_at')->update(['voided_at' => now(), 'voided_by' => $actor, 'updated_at' => now()]);
            if ($data['destination'] !== 'unclassified') {
                DB::table('cash_settlement_confirmations')->insert([
                    'organization_id' => $organization, 'cash_movement_id' => $movement, 'destination' => $data['destination'],
                    'settled_on' => $data['settled_on'], 'notes' => $data['notes'] ?? null, 'created_by' => $actor,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }, 3);
    }
}
