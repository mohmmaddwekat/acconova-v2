<?php

namespace App\Queries\Production;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\ProductionRecipeUsage;
use App\Models\StockMovement;
use Illuminate\Pagination\LengthAwarePaginator;

class ProductionHistoryQuery
{
    /**
     * Immutable production history (10 per page) for one finished product, with materials and recipe usage attached.
     *
     * @return LengthAwarePaginator<int, StockMovement>
     */
    public function forProduct(Product $item): LengthAwarePaginator
    {
        $batches = StockMovement::query()
            ->where('product_id', $item->id)->where('type', StockMovementType::ProductionIn)
            ->with(['warehouse', 'productionRunOutput.recipe'])->latest('id')->paginate(10);

        $batchIds = $batches->getCollection()->pluck('id');

        $materials = StockMovement::query()
            ->where('reference_type', 'production')->where('type', StockMovementType::ProductionOut)
            ->whereIn('reference_id', $batchIds)->with('product')->get()->groupBy('reference_id');

        $usages = ProductionRecipeUsage::query()->whereIn('production_movement_id', $batchIds)
            ->with('recipe:id,version')->get()->keyBy('production_movement_id');

        foreach ($batches as $batch) {
            $batch->setRelation('materials', $materials->get($batch->id, collect()));
            $batch->setRelation('recipeUsage', $usages->get($batch->id));
        }

        return $batches;
    }
}
