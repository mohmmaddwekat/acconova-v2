<?php

namespace App\Queries\Production;

use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductionRecipe;
use App\Support\MeasurementUnits;

class ProductionRecipeQuery
{
    /**
     * The active recipe and version history for one finished product.
     *
     * @return array{active: array<string, mixed>|null, versions: mixed}
     */
    public function forProduct(Product $item): array
    {
        $active = ProductionRecipe::query()->where('product_id', $item->id)->where('is_active', true)
            ->with('components.options.rawMaterial')->first();

        $versions = ProductionRecipe::query()->where('product_id', $item->id)->orderByDesc('version')->limit(25)
            ->get(['id', 'version', 'is_active', 'notes', 'created_at']);

        return ['active' => $active ? $this->serialize($active) : null, 'versions' => $versions];
    }

    /**
     * Build the Recipe API representation used by the editor.
     *
     * Canonical quantity_per_unit always uses the Raw Material's stock unit.
     * usage_quantity_per_unit is the same physical rate translated back into
     * the user's preferred working unit.
     *
     * @return array<string, mixed>
     */
    public function serialize(
        ProductionRecipe $recipe,
    ): array {
        $recipe->loadMissing(
            'components.options.rawMaterial',
        );

        $onHandByProduct = InventoryBalance::query()
            ->whereIn(
                'product_id',
                $recipe->components
                    ->flatMap(fn ($component) => $component->options->pluck('raw_material_id'))
                    ->unique(),
            )
            ->selectRaw('product_id, SUM(on_hand) as on_hand')
            ->groupBy('product_id')
            ->pluck('on_hand', 'product_id');

        return [
            'id' => $recipe->id,

            'version' => $recipe->version,

            'is_active' => $recipe->is_active,

            'notes' => $recipe->notes,

            'created_at' => $recipe
                ->created_at
                ->toIso8601String(),

            'components' => $recipe
                ->components
                ->map(
                    fn (
                        $component,
                    ): array => [
                        'id' => $component->id,

                        'name' => $component->name,

                        'position' => $component->position,

                        'is_optional' => (bool) $component->is_optional,

                        'options' => $component
                            ->options
                            ->map(
                                function (
                                    $option,
                                ) use ($onHandByProduct): array {
                                    $raw =
                                        $option
                                            ->rawMaterial;

                                    $usageUnit =
                                        $option
                                            ->usage_unit
                                        ?: $raw
                                            ->unit;

                                    $usageRate =
                                        MeasurementUnits::convertRecipeRate(
                                            $option
                                                ->quantity_per_unit,
                                            (string) $raw
                                                ->unit,
                                            (string) $usageUnit,
                                        );

                                    return [
                                        'id' => $option->id,

                                        'quantity_per_unit' => $option
                                            ->quantity_per_unit,

                                        'usage_unit' => $usageUnit,

                                        'usage_quantity_per_unit' => $usageRate,

                                        'is_default' => $option
                                            ->is_default,

                                        'raw_material' => [
                                            'id' => $raw->id,

                                            'name' => $raw
                                                ->name,

                                            'sku' => $raw
                                                ->sku,

                                            'unit' => $raw
                                                ->unit,

                                            'track_inventory' => $raw
                                                ->tracksInventory(),

                                            'available_quantity' => (string) ($onHandByProduct[$raw->id] ?? '0'),
                                        ],
                                    ];
                                },
                            )
                            ->values(),
                    ],
                )
                ->values(),
        ];
    }
}
