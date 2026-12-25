<?php

namespace App\Queries\Inventory;

use App\Enums\ProductType;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\Warehouse;
use App\Support\InventoryQuantity;
use Illuminate\Support\Collection;

class WarehouseStockQuery
{
    /**
     * The physical products in a warehouse with their balances. Search is server-side
     * (every word must match the name or SKU) and capped at 100 products.
     *
     * @return array{warehouse: array<string, mixed>, products: Collection<int, array<string, mixed>>, total: int}
     */
    public function forWarehouse(Warehouse $warehouse, ?string $search): array
    {
        $query = Product::query()->whereIn('type', [ProductType::Product->value, ProductType::RawMaterial->value]);

        foreach (preg_split('/\s+/u', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
            $query->where(fn ($termQuery) => $termQuery->where('name', 'like', '%'.$term.'%')->orWhere('sku', 'like', '%'.$term.'%'));
        }

        $total = (clone $query)->count();
        $products = $query->orderBy('name')->limit(100)->get();

        $balances = InventoryBalance::query()
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('product_id', $products->pluck('id'))
            ->get()
            ->keyBy('product_id');

        $rows = $products->map(function (Product $product) use ($balances): array {
            /** @var InventoryBalance|null $balance */
            $balance = $balances->get($product->id);
            $onHand = $balance ? InventoryQuantity::toUnits($balance->on_hand) : 0;
            $reserved = $balance ? InventoryQuantity::toUnits($balance->reserved) : 0;

            return [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'unit' => $product->unit,
                'track_inventory' => (bool) $product->track_inventory,
                'low_stock_threshold' => $product->low_stock_threshold,
                'on_hand' => InventoryQuantity::fromUnits($onHand),
                'reserved' => InventoryQuantity::fromUnits($reserved),
                'available' => InventoryQuantity::fromUnits($onHand - $reserved),
            ];
        })->values();

        return [
            'warehouse' => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'is_default' => (bool) $warehouse->is_default,
                'deleted_at' => $warehouse->deleted_at,
            ],
            'products' => $rows,
            'total' => $total,
        ];
    }
}
