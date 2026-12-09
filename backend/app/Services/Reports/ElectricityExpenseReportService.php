<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only electricity analysis of actual payments, including legacy petty-cash notes.
 * This does not create cash movements, rewrite categories or add a second expense.
 */
class ElectricityExpenseReportService
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function forRange(CarbonImmutable $from, CarbonImmutable $to, ?string $openingDate = null): array
    {
        $currency = strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
        $query = DB::table('cash_movements')
            ->where('organization_id', $this->tenant->id())
            ->where('currency', $currency)
            ->where('direction', 'outgoing')
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->whereIn('category', ['operating_expense', 'utilities', 'other_expense', 'other', 'electricity'])
            ->whereDate('movement_date', '>=', $from->toDateString())
            ->whereDate('movement_date', '<=', $to->toDateString())
            ->when($openingDate, fn ($q) => $q->whereDate('movement_date', '>=', $openingDate))
            ->where(fn ($q) => $q->where('method', '!=', 'check')
                ->orWhere(fn ($check) => $check->where('method', 'check')->where('check_status', 'cleared')))
            ->orderByDesc('movement_date')->orderByDesc('id');

        $total = $reviewTotal = 0.0;
        $count = $reviewCount = 0;
        $months = $rows = $review = [];
        foreach ($query->cursor() as $movement) {
            $amount = (float) $movement->amount;
            if ($amount <= 0) {
                continue;
            }

            [$electricity, $uncertain] = $this->classify(
                (string) $movement->category,
                (string) ($movement->cost_center ?? ''),
                (string) ($movement->notes ?? ''),
                $amount,
            );
            $date = substr((string) $movement->movement_date, 0, 10);
            $row = [
                'id' => (int) $movement->id,
                'number' => (string) $movement->number,
                'date' => $date,
                'category' => (string) $movement->category,
                'item' => $movement->cost_center,
                'notes' => $movement->notes,
                'payment_amount' => round($amount, 4),
            ];

            if ($electricity > 0) {
                $count++;
                $total += $electricity;
                $month = substr($date, 0, 7);
                $months[$month] = ($months[$month] ?? 0.0) + $electricity;
                if (count($rows) < 200) {
                    $rows[] = [...$row, 'amount' => round($electricity, 4)];
                }
            }
            if ($uncertain > 0) {
                $reviewCount++;
                $reviewTotal += $uncertain;
                if (count($review) < 200) {
                    $review[] = [...$row, 'amount' => round($uncertain, 4)];
                }
            }
        }
        ksort($months);

        return [
            'currency' => $currency,
            'total' => round($total, 4),
            'count' => $count,
            'months' => array_map(fn ($value): float => round($value, 4), $months),
            'rows' => $rows,
            'review_total' => round($reviewTotal, 4),
            'review_count' => $reviewCount,
            'review' => $review,
        ];
    }

    /** @return array{0: float, 1: float} confirmed amount and amount needing review */
    private function classify(string $category, string $item, string $notes, float $amount): array
    {
        // The historical importer wrote each component as "name amount | name amount".
        // Only split it when every component parses and reconciles to the original payment.
        if (preg_match('/^\s*مصاريف نثرية\s*:\s*(.*)$/us', $notes, $match) === 1) {
            $electricity = $uncertain = $sum = 0.0;
            $hasElectricity = $this->mentionsElectricity($notes);
            foreach (explode('|', $match[1]) as $part) {
                if (preg_match('/^\s*(.+?)\s+([0-9]+(?:\.[0-9]+)?)\s*$/us', $part, $fields) !== 1) {
                    return [0.0, $hasElectricity ? $amount : 0.0];
                }
                $value = (float) $fields[2];
                $sum += $value;
                if ($this->isElectricity($fields[1])) {
                    $electricity += $value;
                } elseif ($this->mentionsElectricity($fields[1])) {
                    $uncertain += $value;
                }
            }
            if (abs($sum - $amount) > 0.00005) {
                return [0.0, $hasElectricity ? $amount : 0.0];
            }

            return [$electricity, $uncertain];
        }

        if ($this->mentionsWater($item.' '.$notes) && ($category === 'electricity' || $this->mentionsElectricity($item.' '.$notes))) {
            return [0.0, $amount];
        }
        if ($category === 'electricity' || $this->isElectricity($item)) {
            return [$amount, 0.0];
        }
        if ($this->isElectricity($notes)) {
            return [$amount, 0.0];
        }
        if ($this->mentionsElectricity($item.' '.$notes) || ($category === 'utilities' && ! $this->mentionsWater($item.' '.$notes))) {
            return [0.0, $amount];
        }

        return [0.0, 0.0];
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower(strtr($value, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه']))) ?? '');
    }

    private function mentionsElectricity(string $value): bool
    {
        return preg_match('/كهرب|electricity|electric bill|power bill/u', $this->normalize($value)) === 1;
    }

    private function mentionsWater(string $value): bool
    {
        return preg_match('/مياه|ماء|ميه|(?:^|\s)المي(?:\s|$)|water/u', $this->normalize($value)) === 1;
    }

    private function isElectricity(string $value): bool
    {
        $value = $this->normalize($value);
        if (! $this->mentionsElectricity($value) || $this->mentionsWater($value)) {
            return false;
        }
        if (preg_match('/[|+&،؛;]|\sو\s|صيان|تصليح|اسلاك|تمديد|ادوات|شراء/u', $value) === 1) {
            return false;
        }

        return preg_match('/^(?:(?:دفعه|دفع|فاتوره|شحن|تسديد|عداد|اشتراك|قيمه)\s+)?(?:ال)?كهرب(?:اء|ا|ه)?(?:\s|$|[-:])/u', $value) === 1
            || preg_match('/^(?:electricity|electric bill|power bill)(?:\s|$|[-:])/u', $value) === 1;
    }
}
