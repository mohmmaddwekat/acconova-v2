<?php

namespace App\Queries\Inventory;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class WarehouseListQuery
{
    /**
     * Warehouses by lifecycle state (active, deleted or all), default first, with stock counters.
     *
     * @return Collection<int, Warehouse>
     */
    public function list(string $status): Collection
    {
        $query = Warehouse::query();

        if ($status === 'deleted') {
            $query->onlyTrashed();
        } elseif ($status === 'all') {
            $query->withTrashed();
        }

        return $query
            ->withCount($this->counters())
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    /**
     * Attach the stock counters to a warehouse that is already loaded.
     */
    public function withCounters(Warehouse $warehouse): Warehouse
    {
        return $warehouse->loadCount($this->counters());
    }

    /**
     * Products holding physical or reserved stock, and how many stock movements the warehouse has.
     *
     * @return array<int|string, mixed>
     */
    private function counters(): array
    {
        return [
            'balances as stocked_products_count' => fn (Builder $balances) => $balances->where(
                fn (Builder $stock) => $stock->where('on_hand', '!=', 0)->orWhere('reserved', '!=', 0),
            ),
            'stockMovements as stock_movements_count',
        ];
    }
}
