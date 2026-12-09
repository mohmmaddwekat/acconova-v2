<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

class ChequeCashAuditService
{
    /**
     * Trace endorsed cheques without changing their statuses or the cash balance.
     * Legacy matches are only candidates; an identical cheque number is not proof.
     */
    public function forRange(int $organization, string $currency, string $start, string $end): array
    {
        $rows = DB::table('cash_movements')
            ->where('organization_id', $organization)
            ->where('currency', $currency)
            ->where('method', 'check')
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->whereDate('movement_date', '<=', $end)
            ->get(['id', 'number', 'direction', 'amount', 'movement_date', 'check_number', 'check_bank', 'check_due_date', 'check_status', 'method_details']);
        $receipts = $rows->where('direction', 'incoming')->keyBy('id');
        $payments = $rows->where('direction', 'outgoing')->values();
        $explicit = [];
        $claimed = [];
        foreach ($payments as $payment) {
            $details = json_decode((string) $payment->method_details, true);
            $linked = (int) ($details['endorsed_movement_id'] ?? 0);
            if ($linked > 0) {
                $explicit[$payment->id] = $linked;
                $claimed[$linked] = ($claimed[$linked] ?? 0) + 1;
            }
        }
        $receiptKeys = $receipts->groupBy(fn ($row): string => $this->key($row));
        $paymentKeys = $payments->groupBy(fn ($row): string => $this->key($row));
        $matched = [];
        $pairs = [];
        $positive = $negative = 0.0;
        $pairCount = 0;
        $unlinked = [];
        $unlinkedTotal = 0.0;
        $unlinkedCount = 0;

        foreach ($payments as $payment) {
            $linked = $explicit[$payment->id] ?? null;
            $kind = 'linked';
            if ($linked !== null) {
                $receipt = $claimed[$linked] === 1 ? $receipts->get($linked) : null;
            } else {
                $key = $this->key($payment);
                $candidates = $receiptKeys->get($key, collect());
                $receipt = $key !== '' && $candidates->count() === 1 && $paymentKeys->get($key, collect())->count() === 1
                    ? $candidates->first() : null;
                if ($receipt && isset($claimed[$receipt->id])) {
                    $receipt = null;
                }
                $kind = 'possible';
            }
            if (! $receipt || isset($matched[$receipt->id]) || abs((float) $receipt->amount - (float) $payment->amount) > 0.00005
                || substr((string) $receipt->movement_date, 0, 10) > substr((string) $payment->movement_date, 0, 10)) {
                continue;
            }
            $matched[$receipt->id] = true;
            $receiptAmount = $this->included($receipt, $start);
            $paymentAmount = $this->included($payment, $start);
            // Only compare statuses of pairs whose two recorded dates are in scope.
            // Different-period pairs are not a same-period status discrepancy.
            if (substr((string) $receipt->movement_date, 0, 10) < $start
                || substr((string) $payment->movement_date, 0, 10) < $start) {
                continue;
            }
            $net = $receiptAmount - $paymentAmount;
            if (abs($net) < 0.00005) {
                continue;
            }
            $pairCount++;
            $positive += max(0, $net);
            $negative += max(0, -$net);
            $pairs[] = [
                'match' => $kind,
                'check_number' => $receipt->check_number,
                'bank' => $receipt->check_bank,
                'receipt' => $this->row($receipt),
                'payment' => $this->row($payment),
                'net' => round($net, 4),
            ];
        }

        foreach ($receipts as $receipt) {
            $amount = $this->included($receipt, $start);
            if ($amount <= 0 || isset($matched[$receipt->id])) {
                continue;
            }
            $unlinkedCount++;
            $unlinkedTotal += $amount;
            $unlinked[] = [...$this->row($receipt), 'check_number' => $receipt->check_number, 'bank' => $receipt->check_bank];
        }

        usort($pairs, fn (array $a, array $b): int => abs($b['net']) <=> abs($a['net']));
        usort($unlinked, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        return [
            'pair_count' => $pairCount,
            'positive' => round($positive, 4),
            'negative' => round($negative, 4),
            'pairs' => array_slice($pairs, 0, 100),
            'unlinked_count' => $unlinkedCount,
            'unlinked_total' => round($unlinkedTotal, 4),
            'unlinked' => array_slice($unlinked, 0, 100),
        ];
    }

    private function key(object $row): string
    {
        $number = trim((string) $row->check_number);
        $bank = mb_strtolower(preg_replace('/\s+/u', '', (string) $row->check_bank) ?? '');
        $due = substr((string) $row->check_due_date, 0, 10);
        if ($number === '' || $bank === '' || $due === '') {
            return '';
        }
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        $number = $digits !== '' ? (ltrim($digits, '0') ?: '0') : mb_strtolower($number);

        return $number.'|'.$bank.'|'.$due.'|'.number_format((float) $row->amount, 4, '.', '');
    }

    private function included(object $row, string $start): float
    {
        return $row->check_status === 'cleared' && substr((string) $row->movement_date, 0, 10) >= $start
            ? (float) $row->amount : 0.0;
    }

    private function row(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'number' => $row->number,
            'date' => substr((string) $row->movement_date, 0, 10),
            'status' => $row->check_status,
            'amount' => (float) $row->amount,
        ];
    }
}
