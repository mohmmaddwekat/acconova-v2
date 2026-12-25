<?php

namespace App\Queries\Inventory;

use App\Http\Resources\StockMovementResource;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\InventoryQuantity;

class ProductInventoryDetailQuery
{
    /**
     * One product's live warehouse balances, warehouse choices and recent stock history, as the drawer shows them.
     *
     * @return array<string, mixed>
     */
    public function detail(Product $product): array
    {
        $product = $product->fresh();
        $onHandUnits = 0;
        $reservedUnits = 0;

        $balanceRows = InventoryBalance::query()
            ->where('product_id', $product->id)
            ->with('warehouse')
            ->get()
            ->sortBy(fn (InventoryBalance $balance) => $balance->warehouse?->name ?? '')
            ->values()
            ->map(function (InventoryBalance $balance) use (&$onHandUnits, &$reservedUnits): array {
                $onHand = InventoryQuantity::toUnits($balance->on_hand);
                $reserved = InventoryQuantity::toUnits($balance->reserved);
                $onHandUnits += $onHand;
                $reservedUnits += $reserved;

                return [
                    'warehouse' => [
                        'id' => $balance->warehouse->id,
                        'code' => $balance->warehouse->code,
                        'name' => $balance->warehouse->name,
                        'is_default' => (bool) $balance->warehouse->is_default,
                        'deleted_at' => $balance->warehouse->deleted_at,
                    ],
                    'on_hand' => InventoryQuantity::fromUnits($onHand),
                    'reserved' => InventoryQuantity::fromUnits($reserved),
                    'available' => InventoryQuantity::fromUnits($onHand - $reserved),
                ];
            })
            ->all();

        $warehouses = Warehouse::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'is_default'])
            ->map(fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'is_default' => (bool) $warehouse->is_default,
            ])->all();

        $movements = StockMovement::query()
            ->where('product_id', $product->id)
            ->with(['product:id,name,sku', 'warehouse:id,code,name'])
            ->latest()->limit(25)->get();

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'cost_price' => $product->cost_price,
            'track_inventory' => (bool) $product->track_inventory,
            'low_stock_threshold' => $product->low_stock_threshold,
            'on_hand' => InventoryQuantity::fromUnits($onHandUnits),
            'reserved' => InventoryQuantity::fromUnits($reservedUnits),
            'available' => InventoryQuantity::fromUnits($onHandUnits - $reservedUnits),
            'balances' => $balanceRows,
            'warehouses' => $warehouses,
            'recent_movements' => StockMovementResource::collection($movements)->resolve(),
        ];
    }
}
