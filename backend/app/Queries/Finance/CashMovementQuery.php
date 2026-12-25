<?php

namespace App\Queries\Finance;

use App\Models\CashMovement;
use App\Services\Finance\PettyExpenseCategories;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Cash movement lists, aggregates and duplicate lookups.
 */
class CashMovementQuery
{
    /**
     * @param  array<string, mixed>  $data  validated list filters
     * @return Builder<CashMovement>
     */
    public function filtered(array $data, bool $misc): Builder
    {
        return CashMovement::query()
            /* Walk-in (متفرقات) receipts live on their own page, not in the normal receipts list. */
            ->where('is_misc_sale', $misc)
            ->when($data['direction'] ?? null, fn ($query, $direction) => $query->where('direction', $direction))
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status),
                /* Reversed movements and their reversal entries live in the finance archive. */
                fn ($query) => $query->where('status', '!=', 'reversed')->whereNull('reversal_of_id'),
            )
            ->when($data['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when($data['party_id'] ?? null, fn ($query, $partyId) => $query->where('party_id', $partyId))
            ->when($data['petty'] ?? false, fn ($query) => $query->whereNull('party_id')->whereIn('category', PettyExpenseCategories::ALL))
            ->when($data['exclude_petty'] ?? false, fn ($query) => $query->whereNot(fn ($inner) => $inner->whereNull('party_id')->whereIn('category', PettyExpenseCategories::ALL)))
            ->when($data['government'] ?? false, fn ($query) => $query->whereIn('category', ['tax_payment', 'government_fee']))
            ->when($data['method'] ?? null, fn ($query, $method) => $query->where('method', $method))
            ->when($data['date_from'] ?? null, fn ($query, $date) => $query->whereDate('movement_date', '>=', $date))
            ->when($data['date_to'] ?? null, fn ($query, $date) => $query->whereDate('movement_date', '<=', $date))
            ->when($data['min_amount'] ?? null, fn ($query, $amount) => $query->where('amount', '>=', $amount))
            ->when($data['max_amount'] ?? null, fn ($query, $amount) => $query->where('amount', '<=', $amount))
            ->when($data['search'] ?? null, function ($query, $search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner
                        ->where('number', 'like', '%'.$search.'%')
                        ->orWhere('reference', 'like', '%'.$search.'%')
                        ->orWhere('notes', 'like', '%'.$search.'%')
                        ->orWhereHas('party', fn ($party) => $party
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('company_name', 'like', '%'.$search.'%'));
                });
            });
    }

    /**
     * The totals are aggregated in SQL instead of loading every matching
     * movement into memory.
     *
     * @param  Builder<CashMovement>  $filtered
     * @return Collection<int, object>
     */
    public function summaryGroups(Builder $filtered): Collection
    {
        return (clone $filtered)
            ->toBase()
            ->reorder()
            ->selectRaw('direction, status, method, check_status, (reversal_of_id is null) as is_original, count(*) as row_count, sum(amount) as total_amount')
            ->groupBy('direction', 'status', 'method', 'check_status', 'is_original')
            ->get();
    }

    /**
     * @param  Builder<CashMovement>  $filtered
     * @param  array<string, mixed>  $data  validated list filters (sort, sort_direction)
     * @return Builder<CashMovement>
     */
    public function pageQuery(Builder $filtered, array $data): Builder
    {
        return (clone $filtered)
            ->with(['party:id,name,company_name', 'allocations.document:id,number'])
            ->withSum('allocations as allocated_total', 'amount')
            ->tap(function ($query) use ($data): void {
                $columns = [
                    'number' => 'number',
                    'date' => 'movement_date',
                    'category' => 'category',
                    'method' => 'method',
                    'reference' => 'reference',
                    'amount' => 'amount',
                    'status' => 'status',
                ];
                $sort = $data['sort'] ?? null;
                $direction = ($data['sort_direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

                if ($sort === 'party') {
                    $query->orderByRaw('(select coalesce(nullif(parties.company_name, ""), parties.name) from parties where parties.id = cash_movements.party_id) '.$direction)->orderByDesc('id');
                } elseif ($sort !== null && isset($columns[$sort])) {
                    $query->orderBy($columns[$sort], $direction)->orderByDesc('id');
                } else {
                    $query->latest('movement_date')->latest('id');
                }
            });
    }

    /**
     * Possible duplicates of a movement being entered (same direction, amount
     * and party within three days).
     *
     * @param  array<string, mixed>  $data  validated duplicate-check input
     * @return EloquentCollection<int, CashMovement>
     */
    public function similarToInput(array $data): EloquentCollection
    {
        $date = Carbon::parse($data['movement_date']);

        return CashMovement::query()
            ->where('direction', $data['direction'])
            ->whereIn('status', ['draft', 'posted'])
            ->whereBetween('movement_date', [$date->copy()->subDays(3)->toDateString(), $date->copy()->addDays(3)->toDateString()])
            ->whereRaw('ABS(amount - ?) <= 0.0001', [(float) $data['amount']])
            ->when(! empty($data['party_id']), fn ($query) => $query->where('party_id', (int) $data['party_id']))
            ->when(! empty($data['exclude_id']), fn ($query) => $query->where('id', '!=', (int) $data['exclude_id']))
            ->latest('movement_date')
            ->latest('id')
            ->limit(5)
            ->get();
    }

    /**
     * Other movements that look like the one about to be posted. A correction
     * draft intentionally resembles the movement it replaces, so that source
     * does not count as a duplicate of its own correction.
     *
     * @return EloquentCollection<int, CashMovement>
     */
    public function similarTo(CashMovement $movement): EloquentCollection
    {
        return CashMovement::query()
            ->where('id', '!=', $movement->id)
            ->where('direction', $movement->direction)
            ->whereIn('status', ['draft', 'posted'])
            ->whereBetween('movement_date', [
                $movement->movement_date->copy()->subDays(3)->toDateString(),
                $movement->movement_date->copy()->addDays(3)->toDateString(),
            ])
            ->whereRaw('ABS(amount - ?) <= 0.0001', [(float) $movement->amount])
            ->when($movement->party_id, fn ($query) => $query->where('party_id', $movement->party_id))
            ->when($movement->corrected_from_id, fn ($query) => $query->where('id', '!=', $movement->corrected_from_id))
            ->latest('movement_date')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'number', 'movement_date', 'amount', 'method', 'reference']);
    }
}
