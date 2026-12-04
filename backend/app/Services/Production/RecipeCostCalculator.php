<?php

namespace App\Services\Production;

use App\Models\FinancialDocumentLine;
use App\Models\Product;
use App\Models\ProductionRecipe;
use App\Support\SqlDates;
use Illuminate\Support\Facades\DB;

class RecipeCostCalculator
{
    /**
     * Unit cost of every product that has an active recipe: the sum of each
     * component's default raw material cost times its quantity per unit.
     * Optional components (a filler used only while it is in stock) are left
     * out: they cost something only in the months they were actually used,
     * which `optionalUsage()` gives.
     *
     * @return array<int, string>
     */
    public function costs(): array
    {
        $costs = [];

        foreach (ProductionRecipe::query()->where('is_active', true)->with('components.options.rawMaterial')->get() as $recipe) {
            $total = 0.0;

            foreach ($recipe->components as $component) {
                if ($component->is_optional) {
                    continue;
                }

                $option = $component->options->firstWhere('is_default', true) ?? $component->options->first();

                if ($option?->rawMaterial) {
                    $total += (float) $option->quantity_per_unit * (float) $option->rawMaterial->cost_price;
                }
            }

            $costs[$recipe->product_id] = number_format($total, 4, '.', '');
        }

        return $costs;
    }

    /**
     * What the optional components really cost per unit produced, month by
     * month: the raw material actually consumed for the product in that month
     * (at its current cost), divided by the units of the product made in the
     * month. A month where the optional material was never used has no entry.
     *
     * @return array<string, array<int, float>> month (Y-m) => product id => cost per unit
     */
    public function optionalUsage(): array
    {
        $optionalByProduct = [];

        foreach (ProductionRecipe::query()->where('is_active', true)->with('components.options')->get() as $recipe) {
            foreach ($recipe->components->where('is_optional', true) as $component) {
                foreach ($component->options as $option) {
                    $optionalByProduct[$recipe->product_id][(int) $option->raw_material_id] = true;
                }
            }
        }

        if ($optionalByProduct === []) {
            return [];
        }

        $units = DB::table('production_run_outputs as o')
            ->join('production_runs as r', 'r.id', '=', 'o.production_run_id')
            ->whereNull('r.deleted_at')
            ->whereNull('o.reversed_at')
            ->whereIn('r.status', ['posted', 'partially_reversed'])
            ->whereIn('o.product_id', array_keys($optionalByProduct))
            ->selectRaw(SqlDates::yearMonth('r.occurred_on').' as month, o.product_id, sum(o.quantity) as quantity')
            ->groupBy('month', 'o.product_id')
            ->get();

        $used = DB::table('production_run_materials as m')
            ->join('production_run_outputs as o', 'o.id', '=', 'm.production_run_output_id')
            ->join('production_runs as r', 'r.id', '=', 'o.production_run_id')
            ->join('products as raw', 'raw.id', '=', 'm.raw_material_id')
            ->whereNull('r.deleted_at')
            ->whereNull('o.reversed_at')
            ->whereIn('r.status', ['posted', 'partially_reversed'])
            ->whereIn('o.product_id', array_keys($optionalByProduct))
            ->selectRaw(SqlDates::yearMonth('r.occurred_on').' as month, o.product_id, m.raw_material_id, sum(m.actual_quantity * raw.cost_price) as cost')
            ->groupBy('month', 'o.product_id', 'm.raw_material_id')
            ->get();

        $quantities = [];

        foreach ($units as $row) {
            $quantities[$row->month][(int) $row->product_id] = (float) $row->quantity;
        }

        $costs = [];

        foreach ($used as $row) {
            $productId = (int) $row->product_id;

            if (! isset($optionalByProduct[$productId][(int) $row->raw_material_id])) {
                continue;
            }

            $quantity = $quantities[$row->month][$productId] ?? 0.0;

            if ($quantity > 0) {
                $costs[$row->month][$productId] = ($costs[$row->month][$productId] ?? 0.0) + (float) $row->cost / $quantity;
            }
        }

        return $costs;
    }

    /**
     * Store recipe costs on the products and fill the missing cost snapshot of
     * sale invoice lines so margins reflect materials instead of showing 100%.
     *
     * @return array{products: int, lines: int}
     */
    public function apply(): array
    {
        return DB::transaction(function (): array {
            $products = 0;

            foreach ($this->costs() as $productId => $cost) {
                $products += Product::query()->whereKey($productId)->update(['cost_price' => $cost]);
            }

            $lines = FinancialDocumentLine::query()
                ->whereIn('financial_document_id', DB::table('financial_documents')->where('kind', 'sale_invoice')->select('id'))
                ->where(fn ($query) => $query->whereNull('cost_price_snapshot')->orWhere('cost_price_snapshot', 0))
                ->whereIn('product_id', Product::query()->where('cost_price', '>', 0)->select('id'))
                ->update(['cost_price_snapshot' => DB::raw('(select cost_price from products where products.id = financial_document_lines.product_id)')]);

            return ['products' => $products, 'lines' => $lines];
        });
    }
}
