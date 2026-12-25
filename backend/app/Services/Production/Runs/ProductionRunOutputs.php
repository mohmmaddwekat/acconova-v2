<?php

namespace App\Services\Production\Runs;

use App\Enums\ProductType;
use App\Events\ProductionRunOutputReversed;
use App\Exceptions\SafeValidationException;
use App\Models\Product;
use App\Models\ProductionRecipe;
use App\Models\ProductionRun;
use App\Models\ProductionRunMaterial;
use App\Models\ProductionRunOutput;
use App\Models\Warehouse;
use App\Support\InventoryQuantity;
use App\Support\ProductionSuggestion;

/**
 * Replaces draft outputs and marks outputs reversed.
 */
class ProductionRunOutputs
{
    /**
     * Replace Draft outputs and their authoritative actual material rows.
     *
     * @param  list<array<string, mixed>>  $outputs
     */
    public function replaceDraftOutputs(
        ProductionRun $run,
        array $outputs,
        string $occurredOn,
    ): void {
        app(ProductionRunGuards::class)->guardDraft(
            $run,
        );

        if ($outputs === []) {
            throw SafeValidationException::forField(
                'outputs',
                'production_run_outputs_required',
            );
        }

        app(ProductionRunGuards::class)->guardDuplicate($run, $outputs, $occurredOn);

        $run
            ->outputs()
            ->delete();

        foreach (
            $outputs as $outputIndex => $outputData
        ) {
            $product =
                Product::query()
                    ->findOrFail(
                        (int) $outputData['product_id'],
                    );

            if (
                $product->type !==
                ProductType::Product
            ) {
                throw SafeValidationException::forField(
                    'outputs',
                    'production_run_product_invalid',
                );
            }

            if (! $product->tracksInventory()) {
                throw SafeValidationException::forField(
                    'outputs',
                    'production_run_inventory_not_tracked',
                );
            }

            $warehouse =
                Warehouse::query()
                    ->findOrFail(
                        (int) $outputData['warehouse_id'],
                    );

            $quantityUnits =
                InventoryQuantity::toUnits(
                    (string) $outputData['quantity'],
                );

            if ($quantityUnits <= 0) {
                throw SafeValidationException::forField(
                    'outputs',
                    'production_run_quantity_positive',
                );
            }

            $recipeId =
                isset(
                    $outputData['recipe_id'],
                )
                ? (int) $outputData['recipe_id']
                : null;

            $recipe =
                $recipeId !==
                null
                ? ProductionRecipe::query()
                    ->findOrFail(
                        $recipeId,
                    )
                : null;

            if (
                $recipe !== null
                && (int) $recipe->product_id !==
                (int) $product->id
            ) {
                throw SafeValidationException::forField(
                    'outputs',
                    'production_run_recipe_invalid',
                );
            }

            $selections =
                $outputData['selections']
                ?? [];

            $quantity =
                InventoryQuantity::fromUnits(
                    $quantityUnits,
                );

            /*
             * Recipe calculation only creates the suggestion snapshot. An
             * inactive historical Recipe is acceptable because it has zero
             * authority over Inventory.
             */
            $snapshot =
                app(ProductionSuggestion::class)
                    ->snapshot(
                        $product,
                        $recipe,
                        $quantity,
                        $selections,
                    );

            $output =
                ProductionRunOutput::create([
                    'production_run_id' => $run->id,

                    'line_number' => $outputIndex
                        + 1,

                    'product_id' => $product->id,

                    'warehouse_id' => $warehouse->id,

                    'production_recipe_id' => $recipe?->id,

                    'quantity' => $quantity,

                    'selections' => $recipe
                        ? $selections
                        : [],

                    'material_sources' => [],

                    'recipe_snapshot' => $snapshot,
                ]);

            $seenPairs = [];

            foreach (
                $outputData['materials'] as $materialIndex => $materialData
            ) {
                $raw =
                    Product::query()
                        ->findOrFail(
                            (int) $materialData['raw_material_id'],
                        );

                if (
                    $raw->type !==
                    ProductType::RawMaterial
                ) {
                    throw SafeValidationException::forField(
                        'outputs',
                        'production_run_material_invalid',
                    );
                }

                if (! $raw->tracksInventory()) {
                    throw SafeValidationException::forField(
                        'outputs',
                        'production_run_inventory_not_tracked',
                    );
                }

                $sourceWarehouse =
                    Warehouse::query()
                        ->findOrFail(
                            (int) $materialData['warehouse_id'],
                        );

                $actualUnits =
                    InventoryQuantity::toUnits(
                        (string) $materialData['actual_quantity'],
                    );

                if ($actualUnits <= 0) {
                    throw SafeValidationException::forField(
                        'outputs',
                        'production_run_quantity_positive',
                    );
                }

                $pair =
                    $raw->id
                    .':'
                    .$sourceWarehouse->id;

                if (
                    isset(
                        $seenPairs[$pair],
                    )
                ) {
                    throw SafeValidationException::forField(
                        'outputs',
                        'production_run_duplicate_material',
                    );
                }

                $seenPairs[$pair] =
                    true;

                ProductionRunMaterial::create([
                    'production_run_output_id' => $output->id,

                    'line_number' => $materialIndex
                        + 1,

                    'raw_material_id' => $raw->id,

                    'warehouse_id' => $sourceWarehouse->id,

                    'actual_quantity' => InventoryQuantity::fromUnits(
                        $actualUnits,
                    ),

                    'note' => $materialData['note']
                        ?? null,
                ]);
            }
        }
    }

    /**
     * Mark one output as historically reversed and emit its after-commit hook.
     */
    public function markOutputReversed(
        ProductionRun $run,
        ProductionRunOutput $output,
        string $reason,
        int $actorId,
    ): void {
        $output->forceFill([
            'reversed_by' => $actorId,

            'reversed_at' => now(),

            'reversal_reason' => $reason,
        ])->save();

        ProductionRunOutputReversed::dispatch(
            (int) $run
                ->organization_id,
            $run->id,
            $output->id,
            $output->product_id,
            $reason,
            $actorId,
        );
    }
}
