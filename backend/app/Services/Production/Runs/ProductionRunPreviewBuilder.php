<?php

namespace App\Services\Production\Runs;

use App\Models\InventoryBalance;
use App\Models\ProductionRun;
use App\Models\ProductionRunMaterial;
use App\Support\InventoryQuantity;

/**
 * Builds the cost, stock and output preview of a production run.
 */
class ProductionRunPreviewBuilder
{
    /**
     * Build aggregate Actual Consumption Preview plus optional Recipe variance.
     *
     * @return array<string, mixed>
     */
    public function buildPreview(
        ProductionRun $run,
    ): array {
        $requirements = [];

        $outputs = [];

        foreach (
            $run->outputs as $output
        ) {
            $actualByRaw = [];

            foreach (
                $output->materials as $material
            ) {
                $actualUnits =
                    InventoryQuantity::toUnits(
                        $material
                            ->actual_quantity,
                    );

                $actualByRaw[$material
                    ->raw_material_id] =
                    (
                        $actualByRaw[$material
                            ->raw_material_id]
                        ?? 0
                    )
                    + $actualUnits;

                $key =
                    $material->warehouse_id
                    .':'
                    .$material
                        ->raw_material_id;

                if (
                    ! isset(
                        $requirements[$key],
                    )
                ) {
                    $requirements[$key] = [
                        'material' => $material,

                        'required_units' => 0,
                    ];
                }

                $requirements[$key]['required_units'] +=
                    $actualUnits;
            }

            $suggestedByRaw = [];

            foreach (
                (
                    $output
                        ->recipe_snapshot['components']
                    ?? []
                ) as $component
            ) {
                $rawId =
                    (int) $component['raw_material_id'];

                $suggestedByRaw[$rawId] =
                    (
                        $suggestedByRaw[$rawId]
                        ?? 0
                    )
                    +
                    InventoryQuantity::toUnits(
                        (string) $component['required_quantity'],
                    );
            }

            $comparison = [];

            $rawIds =
                collect(
                    array_keys(
                        $actualByRaw,
                    ),
                )
                    ->merge(
                        array_keys(
                            $suggestedByRaw,
                        ),
                    )
                    ->unique()
                    ->sort()
                    ->values();

            foreach (
                $rawIds as $rawId
            ) {
                $actual =
                    $actualByRaw[$rawId]
                    ?? 0;

                $suggested =
                    $suggestedByRaw[$rawId]
                    ?? 0;

                $deviation =
                    $actual
                    - $suggested;

                $material =
                    $output
                        ->materials
                        ->firstWhere(
                            'raw_material_id',
                            $rawId,
                        );

                $snapshotComponent =
                    collect(
                        $output
                            ->recipe_snapshot['components']
                            ?? [],
                    )->firstWhere(
                        'raw_material_id',
                        $rawId,
                    );

                $name =
                    $material
                        ?->rawMaterial
                        ?->name
                    ??
                    $snapshotComponent['raw_material_name']
                    ?? '';

                $unit =
                    $material
                        ?->rawMaterial
                        ?->unit
                    ??
                    $snapshotComponent['unit']
                    ?? '';

                $comparison[] = [
                    'raw_material_id' => (int) $rawId,

                    'name' => $name,

                    'unit' => $unit,

                    'suggested' => InventoryQuantity::fromUnits(
                        $suggested,
                    ),

                    'actual' => InventoryQuantity::fromUnits(
                        $actual,
                    ),

                    'deviation' => InventoryQuantity::fromUnits(
                        $deviation,
                    ),

                    'deviation_percent' => $suggested > 0
                        ? round(
                            (
                                $deviation
                                / $suggested
                            )
                                * 100,
                            2,
                        )
                        : null,
                ];
            }

            $outputs[] = [
                'id' => $output->id,

                'product' => [
                    'id' => $output
                        ->product
                        ->id,

                    'name' => $output
                        ->product
                        ->name,

                    'unit' => $output
                        ->product
                        ->unit,
                ],

                'quantity' => $output->quantity,

                'warehouse' => [
                    'id' => $output
                        ->warehouse
                        ->id,

                    'name' => $output
                        ->warehouse
                        ->name,
                ],

                'recipe_version' => $output
                    ->recipe_snapshot['recipe_version']
                    ?? null,

                'comparison' => $comparison,
            ];
        }

        $productIds =
            collect(
                $requirements,
            )
                ->map(
                    fn (
                        array $requirement,
                    ): int => $requirement['material']->raw_material_id,
                )
                ->unique()
                ->values();

        $warehouseIds =
            collect(
                $requirements,
            )
                ->map(
                    fn (
                        array $requirement,
                    ): int => $requirement['material']->warehouse_id,
                )
                ->unique()
                ->values();

        $balances =
            InventoryBalance::query()
                ->whereIn(
                    'product_id',
                    $productIds,
                )
                ->whereIn(
                    'warehouse_id',
                    $warehouseIds,
                )
                ->get()
                ->keyBy(
                    fn (
                        InventoryBalance $balance,
                    ): string => $balance->warehouse_id
                        .':'
                        .$balance
                            ->product_id,
                );

        $allSufficient =
            true;

        $materials = [];

        foreach (
            $requirements as $key => $requirement
        ) {
            /** @var ProductionRunMaterial $material */
            $material =
                $requirement['material'];

            /** @var InventoryBalance|null $balance */
            $balance =
                $balances->get(
                    $key,
                );

            $onHand =
                $balance
                ? InventoryQuantity::toUnits(
                    $balance->on_hand,
                )
                : 0;

            $reserved =
                $balance
                ? InventoryQuantity::toUnits(
                    $balance->reserved,
                )
                : 0;

            $available =
                $onHand
                - $reserved;

            $required =
                $requirement['required_units'];

            $shortage =
                max(
                    0,
                    $required
                        - $available,
                );

            $sufficient =
                $shortage ===
                0;

            if (! $sufficient) {
                $allSufficient =
                    false;
            }

            $materials[] = [
                'raw_material' => [
                    'id' => $material
                        ->rawMaterial
                        ->id,

                    'name' => $material
                        ->rawMaterial
                        ->name,

                    'sku' => $material
                        ->rawMaterial
                        ->sku,

                    'unit' => $material
                        ->rawMaterial
                        ->unit,
                ],

                'warehouse' => [
                    'id' => $material
                        ->warehouse
                        ->id,

                    'name' => $material
                        ->warehouse
                        ->name,

                    'code' => $material
                        ->warehouse
                        ->code,
                ],

                'actual_required' => InventoryQuantity::fromUnits(
                    $required,
                ),

                'on_hand' => InventoryQuantity::fromUnits(
                    $onHand,
                ),

                'reserved' => InventoryQuantity::fromUnits(
                    $reserved,
                ),

                'available' => InventoryQuantity::fromUnits(
                    $available,
                ),

                'shortage' => InventoryQuantity::fromUnits(
                    $shortage,
                ),

                'sufficient' => $sufficient,
            ];
        }

        return [
            'run_id' => $run->id,

            'run_number' => $run->run_number,

            'revision' => $run->revision,

            'all_sufficient' => $allSufficient,

            'output_count' => $run
                ->outputs
                ->count(),

            'outputs' => $outputs,

            'materials' => $materials,
        ];
    }

    /**
     * Preview actual Inventory consumption and optional Recipe suggestions.
     *
     * @return array<string, mixed>
     */
    public function preview(
        ProductionRun $run,
    ): array {
        $run =
            ProductionRun::query()
                ->with(
                    app(ProductionRunGuards::class)->productionRelations(),
                )
                ->findOrFail(
                    $run->id,
                );

        app(ProductionRunGuards::class)->guardDraft(
            $run,
        );

        return $this->buildPreview(
            $run,
        );
    }
}
