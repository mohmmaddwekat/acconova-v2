<?php

namespace App\Services\Finance;

use App\Models\CashMovement;
use App\Queries\Finance\PettyExpenseQuery;
use App\Tenancy\TenantContext;

/**
 * Totals of posted petty expenses, by category and month or item by item.
 */
class PettyExpenseReport
{
    public function __construct(private PettyExpenseQuery $expenses) {}

    /**
     * Posted outgoing payments that have no payee, totalled by category and by month.
     *
     * @return array<string, mixed>
     */
    public function summary(?string $from, ?string $to): array
    {
        $rows = $this->expenses->posted($from, $to)->get(['category', 'movement_date', 'amount']);

        $byCategory = $rows->groupBy('category')->map(fn ($group, $category): array => [
            'category' => $category,
            'count' => $group->count(),
            'total' => $this->money($this->sum($group)),
        ])->sortByDesc(fn (array $row): float => (float) $row['total'])->values();

        $byMonth = $rows->groupBy(fn (CashMovement $row): string => substr((string) $row->movement_date, 0, 7))
            ->map(fn ($group, $month): array => [
                'month' => $month,
                'count' => $group->count(),
                'total' => $this->money($this->sum($group)),
                'categories' => $group->groupBy('category')->map(
                    fn ($inner): string => $this->money($this->sum($inner)),
                )->all(),
            ])->sortKeysDesc()->values();

        return [
            'count' => $rows->count(),
            'total' => $this->money($this->sum($rows)),
            'by_category' => $byCategory,
            'by_month' => $byMonth,
        ];
    }

    /**
     * Every petty expense of the period, each item on its own: one block per item with its
     * payments, count, total, share of the whole and first/last date. Payments without an item
     * name are kept apart per category instead of being lumped into one "other" pile.
     *
     * @return array<string, mixed>
     */
    public function byItem(?string $from, ?string $to): array
    {
        $rows = $this->expenses->posted($from, $to)
            ->orderBy('movement_date')
            ->orderBy('id')
            ->get(['id', 'number', 'category', 'cost_center', 'movement_date', 'amount', 'notes', 'currency']);

        $grand = $this->sum($rows);

        $groups = $rows
            ->groupBy(fn (CashMovement $row): string => filled($row->cost_center)
                ? 'item:'.QuickEntryService::itemKey((string) $row->cost_center)
                : 'category:'.$row->category)
            ->map(function ($group) use ($grand): array {
                /** @var CashMovement $first */
                $first = $group->first();
                $total = $this->sum($group);
                $named = filled($first->cost_center);

                return [
                    'item' => $named ? (string) $first->cost_center : null,
                    'category' => $named ? null : $first->category,
                    'categories' => $group->pluck('category')->unique()->values()->all(),
                    'count' => $group->count(),
                    'total' => $this->money($total),
                    'average' => $this->money($total / max(1, $group->count())),
                    'share' => $grand > 0 ? round($total / $grand * 100, 1) : 0.0,
                    'first_date' => substr((string) $group->first()->movement_date, 0, 10),
                    'last_date' => substr((string) $group->last()->movement_date, 0, 10),
                    'lines' => $group->map(fn (CashMovement $row): array => [
                        'id' => $row->id,
                        'number' => $row->number,
                        'date' => substr((string) $row->movement_date, 0, 10),
                        'category' => $row->category,
                        'amount' => $this->money((float) $row->amount),
                        'notes' => $row->notes,
                    ])->values()->all(),
                ];
            })
            ->sortByDesc(fn (array $group): float => (float) $group['total'])
            ->values();

        return [
            'currency' => (string) ($rows->first()->currency ?? strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'))),
            'count' => $rows->count(),
            'total' => $this->money($grand),
            'groups' => $groups,
        ];
    }

    /**
     * @param  iterable<CashMovement>  $rows
     */
    private function sum(iterable $rows): float
    {
        return (float) collect($rows)->sum(fn (CashMovement $row): float => (float) $row->amount);
    }

    private function money(float $value): string
    {
        return number_format($value, 4, '.', '');
    }
}
