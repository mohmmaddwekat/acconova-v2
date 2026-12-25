<?php

namespace App\Queries\Inventory;

use App\Models\Warehouse;

class WarehouseExportQuery
{
    /**
     * Every warehouse, archived ones included, by code.
     *
     * @return list<list<string>>
     */
    public function rows(): array
    {
        return Warehouse::query()->withTrashed()->orderBy('code')->get()->map(fn (Warehouse $warehouse): array => [
            $warehouse->code,
            $warehouse->name,
            $warehouse->is_default ? 'yes' : 'no',
            $warehouse->deleted_at ? 'archived' : 'active',
        ])->all();
    }
}
