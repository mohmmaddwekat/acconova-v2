<?php

namespace App\Services\Production;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductionCostPeriod;
use App\Services\Reports\PurchaseReportService;
use Carbon\CarbonImmutable;

/**
 * Keeps product costs current without anyone running a command: raw material
 * costs follow recorded comparable prices in recent purchase invoices, then the
 * product costs (materials + wages + running expenses over units produced) are
 * recomputed and stored only when something actually moved.
 */
class ProductCostRefresher
{
    /** Months of purchase invoices that set a raw material's cost. */
    public const PURCHASE_WINDOW_MONTHS = 12;

    public function __construct(
        private readonly PurchaseReportService $purchases,
        private readonly ProductionCostingService $costing,
    ) {}

    /**
     * @return array{materials: int, changed: bool, periods: int, products: int, lines: int}
     */
    public function refresh(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();

        return [
            'materials' => $this->refreshMaterialCosts($today),
            ...$this->refreshProductCosts(),
        ];
    }

    /**
     * Cost of a raw material = weighted recorded invoice price per matching unit and current workspace currency,
     * after line discount and before tax. Missing or incompatible evidence keeps the recorded cost unchanged.
     */
    private function refreshMaterialCosts(CarbonImmutable $today): int
    {
        $prices = $this->purchases->productPrices($today->subMonths(self::PURCHASE_WINDOW_MONTHS)->addDay(), $today);

        if ($prices === []) {
            return 0;
        }

        $updated = 0;

        Product::query()
            ->where('type', ProductType::RawMaterial)
            ->whereIn('id', array_keys($prices))
            ->get()
            ->each(function (Product $material) use ($prices, &$updated): void {
                $evidence = $prices[$material->id];
                if ($evidence['price'] === null || $evidence['unit'] !== trim((string) $material->unit)) {
                    return;
                }
                $price = round($evidence['price'], 4);

                if ($price > 0 && abs($price - (float) $material->cost_price) >= 0.0001) {
                    $material->forceFill(['cost_price' => $price])->saveQuietly();
                    $updated++;
                }
            });

        return $updated;
    }

    /** @return array{changed: bool, periods: int, products: int, lines: int} */
    private function refreshProductCosts(): array
    {
        $rows = $this->costing->compute();
        $stored = ProductionCostPeriod::query()->get()->mapWithKeys(fn (ProductionCostPeriod $period): array => [
            $period->product_id.'|'.$period->period->toDateString() => number_format((float) $period->unit_cost, 4, '.', ''),
        ])->all();

        $fresh = [];

        foreach ($rows as $row) {
            $fresh[$row['product_id'].'|'.$row['period']] = number_format((float) $row['unit_cost'], 4, '.', '');
        }

        if ($fresh === $stored) {
            return ['changed' => false, 'periods' => 0, 'products' => 0, 'lines' => 0];
        }

        return ['changed' => true, ...$this->costing->apply($rows)];
    }
}
