<?php

namespace App\Services\Inventory;

use App\Enums\ProductType;
use App\Models\Product;
use App\Queries\Inventory\InventoryDemandQuery;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Dead stock, reorder suggestions, stock-out forecast and stock ageing for tracked products.
 */
class InventoryIntelligenceReport
{
    public function __construct(private TenantContext $tenant, private InventoryDemandQuery $demand) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $preferences = $this->tenant->organization()->preferences ?? [];
        $leadDays = max(1, (int) ($preferences['inventory_reorder_lead_days'] ?? 14));
        $safetyDays = max(0, (int) ($preferences['inventory_safety_days'] ?? 7));

        $rows = $this->rows($leadDays, $safetyDays);

        $dead = $rows->filter(fn (array $row): bool => in_array($row['dead_stock_bucket'], ['30-59', '60-89', '90+'], true))
            ->sortByDesc('dead_stock_days')->values();
        $reorder = $rows->filter(fn (array $row): bool => (float) $row['reorder_quantity'] > 0.00005)
            ->sortByDesc(fn (array $row): float => (float) $row['reorder_quantity'])->values();
        $stockout = $rows->filter(fn (array $row): bool => $row['stockout_days'] !== null && $row['stockout_days'] <= 30)
            ->sortBy('stockout_days')->values();

        return [
            'settings' => ['lead_days' => $leadDays, 'safety_days' => $safetyDays],
            'summary' => [
                'dead_stock_products' => $dead->count(),
                'dead_stock_capital' => $this->quantity((float) $dead->sum(fn (array $row): float => (float) $row['frozen_capital'])),
                'reorder_products' => $reorder->count(),
                'stockout_30_days' => $stockout->count(),
            ],
            'dead_stock' => $dead->take(80)->values(),
            'reorder_suggestions' => $reorder->take(80)->values(),
            'stockout_forecast' => $stockout->take(80)->values(),
            'aging' => $rows->filter(fn (array $row): bool => (float) $row['available'] > 0)
                ->sortByDesc('inventory_age_days')->take(80)->values(),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(int $leadDays, int $safetyDays): Collection
    {
        $products = Product::query()
            ->whereIn('type', [ProductType::Product->value, ProductType::RawMaterial->value])
            ->where('track_inventory', true)
            ->with('inventoryBalances')
            ->orderBy('name')
            ->get();

        $ids = $products->pluck('id');
        $sales30 = $this->demand->soldQuantity($ids, 30);
        $sales90 = $this->demand->soldQuantity($ids, 90);
        $production30 = $this->demand->productionConsumption($ids, 30);
        $production90 = $this->demand->productionConsumption($ids, 90);
        $lastOutbound = $this->demand->lastOutbound($ids);
        $lastMovement = $this->demand->lastMovement($ids);
        $firstInbound = $this->demand->firstInbound($ids);

        return $products->map(function (Product $product) use ($sales30, $sales90, $production30, $production90, $lastOutbound, $lastMovement, $firstInbound, $leadDays, $safetyDays): array {
            $onHand = (float) $product->inventoryBalances->sum(fn ($balance): float => (float) $balance->on_hand);
            $reserved = (float) $product->inventoryBalances->sum(fn ($balance): float => (float) $balance->reserved);
            $available = max($onHand - $reserved, 0);

            $salesQty30 = (float) ($sales30[$product->id] ?? 0);
            $salesQty90 = (float) ($sales90[$product->id] ?? 0);
            $productionQty30 = (float) ($production30[$product->id] ?? 0);
            $productionQty90 = (float) ($production90[$product->id] ?? 0);

            // Raw materials are often used up by production rather than sold, so demand includes production use.
            // Warehouse-to-warehouse transfers are left out: they do not consume stock for the company.
            $qty30 = $salesQty30 + $productionQty30;
            $qty90 = $salesQty90 + $productionQty90;

            // Prefer the recent 30-day rate, with the slower 90-day rate as a fallback for seasonal products.
            $dailyDemand = $qty30 > 0 ? $qty30 / 30 : $qty90 / 90;
            $reorderQuantity = max($dailyDemand * ($leadDays + $safetyDays) - $available, 0);
            $stockoutDays = $dailyDemand > 0 ? $available / $dailyDemand : null;

            $lastOutboundAt = $lastOutbound[$product->id] ?? null;
            $firstInboundAt = $firstInbound[$product->id] ?? null;
            $deadDays = $lastOutboundAt
                ? Carbon::parse($lastOutboundAt)->diffInDays(now())
                : ($firstInboundAt ? Carbon::parse($firstInboundAt)->diffInDays(now()) : null);

            $deadBucket = match (true) {
                $available <= 0 => 'none',
                $deadDays === null => 'unknown',
                $deadDays >= 90 => '90+',
                $deadDays >= 60 => '60-89',
                $deadDays >= 30 => '30-59',
                default => 'active',
            };

            return [
                'product_id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'unit' => $product->unit,
                'on_hand' => $this->quantity($onHand),
                'reserved' => $this->quantity($reserved),
                'available' => $this->quantity($available),
                'cost_price' => $product->cost_price,
                'frozen_capital' => $this->quantity($available * (float) ($product->cost_price ?? 0)),
                'sales_30_days' => $this->quantity($salesQty30),
                'sales_90_days' => $this->quantity($salesQty90),
                'production_consumption_30_days' => $this->quantity($productionQty30),
                'production_consumption_90_days' => $this->quantity($productionQty90),
                'demand_30_days' => $this->quantity($qty30),
                'demand_90_days' => $this->quantity($qty90),
                'daily_demand' => $this->quantity($dailyDemand),
                'reorder_quantity' => $this->quantity($reorderQuantity),
                'stockout_days' => $stockoutDays === null ? null : round($stockoutDays, 1),
                'last_outbound_at' => $lastOutboundAt,
                'last_movement_at' => $lastMovement[$product->id] ?? null,
                'first_inbound_at' => $firstInboundAt,
                'dead_stock_days' => $deadDays,
                'dead_stock_bucket' => $deadBucket,
                'inventory_age_days' => $firstInboundAt ? Carbon::parse($firstInboundAt)->diffInDays(now()) : null,
            ];
        })->values();
    }

    private function quantity(float $value): string
    {
        return number_format($value, 4, '.', '');
    }
}
