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
            ->whereIn('method', ['check', 'other']);
    }

    private function records(int $organization, string $currency)
    {
        return $this->movements($organization, $currency)->get([
            'id','number','direction','method','amount','movement_date','check_status','method_details','reference','notes',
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
        $unreviewedIn = $unreviewedOut = 0.0;
        $rows = [];
        $count = 0;
        foreach ($records as $row) {
            $date = substr((string) $row->movement_date, 0, 10);
            $inPeriod = $date >= $start && $date <= $to;
            $mark = $marks->get($row->id);
            $markDate = $mark ? substr((string) $mark->settled_on, 0, 10) : null;
            $markInPeriod = $markDate && $markDate >= $start && $markDate <= $to;
            $amount = (float) $row->amount;
            $incoming = $row->direction === 'incoming';
            $isLinked = isset($linked[$row->id]);
            $returned = $row->method === 'check' && in_array($row->check_status, ['bounced','cancelled'], true);
            $eligible = ! $isLinked && ($row->method === 'other' || $row->check_status === 'cleared');
            if ($eligible && $mark && $mark->destination === 'cash' && $markInPeriod) {
                if ($incoming) $confirmedIn += $amount; else $confirmedOut += $amount;
            }
            if ($inPeriod) {
                if ($isLinked) {
                    if ($incoming) $linkedIn += $amount; else $linkedOut += $amount;
                }
                if ($returned) {
                    if ($incoming) $returnedIn += $amount; else $returnedOut += $amount;
                }
                if ($eligible && ! $mark) {
                    if ($incoming) $unreviewedIn += $amount; else $unreviewedOut += $amount;
                }
            }
            if (($inPeriod || $markInPeriod || ($eligible && ! $mark && $date < $start)) && ($eligible || $mark)) {
                $count++;
                $rows[] = [
                    'id' => (int) $row->id, 'number' => $row->number, 'direction' => $row->direction,
                    'method' => $row->method, 'date' => $date, 'amount' => $amount, 'status' => $row->check_status,
                    'eligible' => $eligible, 'linked' => $isLinked, 'reference' => $row->reference, 'notes' => $row->notes,
                    'destination' => $mark?->destination, 'settled_on' => $markDate,
                ];
            }
        }
        usort($rows, fn ($a,$b) => [$a['destination'] !== null, -$a['amount'], -$a['id']] <=> [$b['destination'] !== null, -$b['amount'], -$b['id']]);
        $incoming = (float) $cash['incoming'] + $confirmedIn;
        $outgoing = (float) $cash['outgoing'] + $confirmedOut;
        return [
            'incoming' => round($incoming, 2), 'outgoing' => round($outgoing, 2), 'net' => round($incoming - $outgoing, 2),
            'staff_unspecified' => round((float) $staff, 2), 'net_if_staff_cash' => round($incoming - $outgoing - $staff, 2),
            'confirmed_in' => round($confirmedIn, 2), 'confirmed_out' => round($confirmedOut, 2),
            'endorsed_in' => round($linkedIn, 2), 'endorsed_out' => round($linkedOut, 2),
            'returned_in' => round($returnedIn, 2), 'returned_out' => round($returnedOut, 2),
            'unreviewed_in' => round($unreviewedIn, 2), 'unreviewed_out' => round($unreviewedOut, 2),
            'review_count' => $count, 'review_rows' => array_slice($rows, 0, 100),
        ];
    }

    public function confirm(int $organization, string $currency, int $movement, array $data, int $actor): void
    {
        DB::transaction(function () use ($organization, $currency, $movement, $data, $actor): void {
            DB::table('organizations')->where('id', $organization)->lockForUpdate()->first();
            $row = $this->movements($organization, $currency)->where('id', $movement)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['movement' => ['الحركة غير متاحة للمراجعة.']]);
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
