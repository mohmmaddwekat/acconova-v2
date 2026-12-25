<?php

namespace App\Queries\Inventory;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InventoryOverviewQuery
{
    /**
     * Available stock is calculated from warehouse balances instead of
     * duplicating quantity onto the product.
     */
    private const AVAILABLE_STOCK_SQL = '(SELECT COALESCE(SUM(inventory_balances.on_hand - inventory_balances.reserved), 0)
              FROM inventory_balances
              WHERE inventory_balances.organization_id = products.organization_id
                AND inventory_balances.product_id = products.id)';

    public function __construct(private TenantContext $tenant) {}

    /**
     * @return array{active_warehouses: int, archived_warehouses: int, tracked_products: int, low_stock_products: int, out_of_stock_products: int, inventory_value: string}
     */
    public function metrics(): array
    {
        return [
            'active_warehouses' => Warehouse::query()->count(),
            'archived_warehouses' => Warehouse::query()->onlyTrashed()->count(),
            'tracked_products' => $this->tracked()->count(),
            'low_stock_products' => $this->tracked()
                ->whereNotNull('low_stock_threshold')->where('low_stock_threshold', '>', 0)
                ->whereRaw(self::AVAILABLE_STOCK_SQL.' > 0 AND '.self::AVAILABLE_STOCK_SQL.' <= products.low_stock_threshold')
                ->count(),
            'out_of_stock_products' => $this->tracked()->whereRaw(self::AVAILABLE_STOCK_SQL.' <= 0')->count(),
            'inventory_value' => number_format((float) ($this->inventoryValue() ?? 0), 4, '.', ''),
        ];
    }

    /**
     * @return Collection<int, StockMovement>
     */
    public function recentMovements(): Collection
    {
        return StockMovement::query()
            ->whereHas('product', fn ($query) => $query->whereIn('type', $this->stockTypes()))
            ->with(['product:id,name,sku,type', 'warehouse:id,code,name'])
            ->latest()->limit(10)->get();
    }

    /**
     * @return Builder<Product>
     */
    private function tracked(): Builder
    {
        return Product::query()->whereIn('type', $this->stockTypes())->where('track_inventory', true);
    }

    /**
     * Stock value at cost. Services are left out even if malformed legacy data marks them as tracked.
     */
    private function inventoryValue(): mixed
    {
        return DB::table('inventory_balances as balances')
            ->join('products', 'products.id', '=', 'balances.product_id')
            ->where('balances.organization_id', $this->tenant->id())
            ->where('products.organization_id', $this->tenant->id())
            ->whereNull('products.deleted_at')
            ->whereIn('products.type', $this->stockTypes())
            ->where('products.track_inventory', true)
            ->selectRaw('COALESCE(SUM(balances.on_hand * COALESCE(products.cost_price, 0)), 0) AS inventory_value')
            ->value('inventory_value');
    }

    /**
     * @return list<string>
     */
    private function stockTypes(): array
    {
        return [ProductType::Product->value, ProductType::RawMaterial->value];
    }
}
