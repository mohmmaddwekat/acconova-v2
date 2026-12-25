<?php

namespace App\Queries\Finance;

use App\Models\CashMovement;
use App\Services\Finance\PettyExpenseCategories;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Posted outgoing payments with no payee, in the petty expense categories.
 */
class PettyExpenseQuery
{
    /**
     * @return Builder<CashMovement>
     */
    public function posted(?string $from = null, ?string $to = null): Builder
    {
        return CashMovement::query()
            ->where('direction', 'outgoing')
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->whereNull('party_id')
            ->whereIn('category', PettyExpenseCategories::ALL)
            ->when($from, fn ($query, $date) => $query->whereDate('movement_date', '>=', $date))
            ->when($to, fn ($query, $date) => $query->whereDate('movement_date', '<=', $date));
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, CashMovement>
     *
     * @throws ValidationException when any id is not a posted petty expense
     */
    public function postedByIds(array $ids): Collection
    {
        $movements = $this->posted()->whereIn('id', $ids)->get();

        if ($movements->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'ids' => __('Only posted petty expenses can be changed here.'),
            ]);
        }

        return $movements;
    }
}
