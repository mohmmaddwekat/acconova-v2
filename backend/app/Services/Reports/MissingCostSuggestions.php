<?php

namespace App\Services\Reports;

use App\Models\ProductionRecipe;
use App\Support\MeasurementUnits;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class MissingCostSuggestions
{
    public function __construct(private readonly TenantContext $tenant) {}

    public static function sameUnit(string $left, string $right): bool
    {
        return trim($left) !== '' && trim($right) !== ''
            && MeasurementUnits::normalizeUnit($left) === MeasurementUnits::normalizeUnit($right);
    }

    /** @return array<int, float|null> */
    public function recipePrices(array $ids): array
    {
        $recipes = ProductionRecipe::query()->whereIn('product_id', $ids)->where('is_active', true)
            ->with('components.options.rawMaterial')->get();
        $prices = [];
        foreach ($recipes as $recipe) {
            $prices[$recipe->product_id] = $this->materials($recipe);
        }

        return $prices;
    }

    private function materials(ProductionRecipe $recipe): ?float
    {
        $total = 0.0;
        foreach ($recipe->components as $component) {
            if ($component->is_optional) {
                continue;
            }
            $option = $component->options->firstWhere('is_default', true) ?? $component->options->first();
            $cost = (float) $option?->rawMaterial?->cost_price;
            if ($cost <= 0 || (float) $option->quantity_per_unit <= 0) {
                return null;
            }
            $total += $cost * (float) $option->quantity_per_unit;
        }

        return $total > 0 ? round($total, 8) : null;
    }

    /** @return array<int, array<string, array<string, array{price: float, number: string}>>> */
    public function previousCosts(array $ids, string $currency, string $through): array
    {
        if (! $ids) {
            return [];
        }
        $lines = DB::table('financial_document_lines as l')
            ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
            ->where('d.organization_id', $this->tenant->id())->where('d.currency', $currency)
            ->where('d.kind', 'sale_invoice')->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->whereIn('l.product_id', $ids)->where('l.cost_price_snapshot', '>', 0)
            ->where('d.issue_date', '<=', $through)->orderByDesc('d.issue_date')->orderByDesc('l.id')
            ->select(['l.product_id', 'l.unit_snapshot', 'l.cost_price_snapshot', 'd.issue_date', 'd.number'])->cursor();
        $history = [];
        foreach ($lines as $line) {
            $unit = trim((string) $line->unit_snapshot);
            if ($unit !== '') {
                $history[$line->product_id][MeasurementUnits::normalizeUnit($unit)][substr($line->issue_date, 0, 10)] ??= [
                    'price' => (float) $line->cost_price_snapshot, 'number' => (string) $line->number,
                ];
            }
        }

        return $history;
    }
}
