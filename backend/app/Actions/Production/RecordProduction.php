<?php

namespace App\Actions\Production;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\ProductionRecipe;
use App\Models\ProductionRecipeUsage;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Production\ProductionRecipeService;
use App\Services\Production\ProductionRunService;
use Illuminate\Support\Facades\DB;

class RecordProduction
{
    public function __construct(private ProductionRecipeService $recipes, private ProductionRunService $runs) {}

    /**
     * Record one recipe-driven production batch atomically through a draft production run that is posted at once.
     *
     * @param  array<string, mixed>  $data  validated input
     */
    public function execute(User $user, Product $product, array $data): StockMovement
    {
        $movement = DB::transaction(function () use ($user, $product, $data): StockMovement {
            $item = Product::query()->findOrFail($product->id);
            $recipe = ProductionRecipe::query()->where('product_id', $item->id)->findOrFail((int) $data['recipe_id']);
            $resolved = $this->recipes->resolveForProduction($item, $recipe, (string) $data['quantity'], $data['selections'] ?? []);

            $materials = collect($resolved['materials'])->map(fn (array $material): array => [
                'raw_material_id' => (int) $material['product_id'],
                'warehouse_id' => (int) $data['warehouse_id'],
                'actual_quantity' => (string) $material['quantity'],
            ])->values()->all();

            // Physical inventory changes happen only through ProductionRunService / ProductionRunStockService.
            $draft = $this->runs->createDraft([
                'occurred_on' => today()->toDateString(),
                'note' => $data['note'] ?? null,
                'outputs' => [[
                    'product_id' => $item->id,
                    'warehouse_id' => (int) $data['warehouse_id'],
                    'quantity' => (string) $data['quantity'],
                    'recipe_id' => $recipe->id,
                    'selections' => $data['selections'] ?? [],
                    'materials' => $materials,
                ]],
            ], $user->id);

            $output = $this->runs->post($draft, 1, $user->id)->outputs->first();

            abort_unless($output && $output->postedMovement, 500, 'Posted production movement missing.');

            return $output->postedMovement;
        }, 3);

        $movement->load(['warehouse', 'productionRunOutput.recipe']);
        $movement->setRelation('recipeUsage', ProductionRecipeUsage::query()->where('production_movement_id', $movement->id)->with('recipe:id,version')->first());
        $movement->setRelation('materials', StockMovement::query()
            ->where('reference_type', 'production')->where('reference_id', $movement->id)
            ->where('type', StockMovementType::ProductionOut)->with('product')->get());

        return $movement;
    }
}
