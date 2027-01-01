<?php

namespace App\Services\Production;

use App\Models\AccountingPeriod;
use App\Models\FinancialDocumentLine;
use App\Models\Product;
use App\Models\ProductionCostPeriod;
use App\Support\SqlDates;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ProductionCostingService
{
    /**
     * Outgoing cash categories that are running costs. Materials, resale
     * goods, tax, assets, corrections and "other" (owner profit withdrawals)
     * are not production overhead.
     */
    public const EXPENSE_CATEGORIES = ['utilities', 'rent', 'shipping_customs', 'operating_expense', 'maintenance'];

    /** Share the overhead equally per unit produced. */
    public const BASIS_UNITS = 'units';

    /** Share the overhead in proportion to quantity times material cost. */
    public const BASIS_MATERIAL = 'material';

    public function __construct(
        private readonly RecipeCostCalculator $recipeCosts,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Compute, per month and product, the unit production cost: raw material
     * cost from the recipe plus the product's share of the wages and running
     * expenses. The overhead is spread over a window of months (the month and
     * the ones before it): everything paid in the window divided by everything
     * produced in it. Dividing one month's bills by that month's output alone
     * made a slow month look expensive (the same wages over a few hundred
     * units cost several times more per unit than over a busy month), and the
     * product's current cost is the latest month's, so it swung with it.
     *
     * @return list<array<string, mixed>>
     */
    public function compute(string $basis = self::BASIS_UNITS, int $smoothMonths = 6): array
    {
        $materialCosts = $this->recipeCosts->costs();
        $optionalUsage = $this->recipeCosts->optionalUsage();
        $production = $this->monthlyProduction();
        $wages = $this->monthlyWages();
        $expenses = $this->monthlyExpenses();
        $window = max(1, $smoothMonths);
        $weightUnits = [];
        $monthWeight = [];

        foreach ($production as $month => $products) {
            $costed = array_filter($products, fn (float $quantity, int $productId): bool => (float) ($materialCosts[$productId] ?? 0) > 0, ARRAY_FILTER_USE_BOTH);
            $costedWeight = 0.0;

            foreach ($costed as $productId => $quantity) {
                $costedWeight += $quantity * (float) $materialCosts[$productId];
            }

            $fallback = $costed === [] ? 1.0 : $costedWeight / array_sum($costed);
            $monthWeight[$month] = 0.0;

            foreach ($products as $productId => $quantity) {
                $weightUnits[$month][$productId] = $basis === self::BASIS_UNITS
                    ? 1.0
                    : ((float) ($materialCosts[$productId] ?? 0) ?: $fallback);
                $monthWeight[$month] += $quantity * $weightUnits[$month][$productId];
            }
        }

        $rows = [];

        foreach ($production as $month => $products) {
            $pool = 0.0;
            $weight = 0.0;
            $wagesPool = 0.0;
            $expensesPool = 0.0;

            for ($back = 0; $back < $window; $back++) {
                $key = CarbonImmutable::parse($month.'-01')->subMonths($back)->format('Y-m');

                $wagesPool += $wages[$key] ?? 0.0;
                $expensesPool += $expenses[$key] ?? 0.0;
                $weight += $monthWeight[$key] ?? 0.0;
            }

            $pool = $wagesPool + $expensesPool;
            $perWeight = $weight > 0 ? $pool / $weight : 0.0;

            foreach ($products as $productId => $quantity) {
                // Materials every unit needs, plus the optional ones only in the months they were really used.
                $materialUnit = (float) ($materialCosts[$productId] ?? 0) + (float) ($optionalUsage[$month][$productId] ?? 0);
                $overheadUnit = $perWeight * $weightUnits[$month][$productId];

                $rows[] = [
                    'product_id' => $productId,
                    'period' => $month.'-01',
                    'quantity_produced' => $quantity,
                    'material_unit_cost' => $materialUnit,
                    'overhead_unit_cost' => $overheadUnit,
                    'unit_cost' => $materialUnit + $overheadUnit,
                    'wages_pool' => $wagesPool / $window,
                    'expenses_pool' => $expensesPool / $window,
                ];
            }
        }

        return $rows;
    }

    /**
     * Replace the stored monthly costs, set each product's current cost to
     * its latest month, and re-cost sale invoice lines using the cost of the
     * month they were sold in (nearest earlier month, else the first).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{periods: int, products: int, lines: int}
     */
    public function apply(array $rows): array
    {
        return DB::transaction(function () use ($rows): array {
            $closed = AccountingPeriod::query()->where('closed', true)->get()
                ->mapWithKeys(fn ($period) => [$period->month->format('Y-m') => true])->all();
            $rows = array_values(array_filter($rows, fn ($row) => ! isset($closed[substr($row['period'], 0, 7)])));
            ProductionCostPeriod::query()->whereNotIn(DB::raw('substr(period, 1, 7)'), array_keys($closed))->delete();

            foreach ($rows as $row) {
                ProductionCostPeriod::query()->create([
                    'product_id' => $row['product_id'],
                    'period' => $row['period'],
                    'quantity_produced' => $this->money($row['quantity_produced']),
                    'material_unit_cost' => $this->money($row['material_unit_cost']),
                    'overhead_unit_cost' => $this->money($row['overhead_unit_cost']),
                    'unit_cost' => $this->money($row['unit_cost']),
                    'wages_pool' => $this->money($row['wages_pool']),
                    'expenses_pool' => $this->money($row['expenses_pool']),
                ]);
            }

            $byProduct = [];

            foreach ($rows as $row) {
                $byProduct[$row['product_id']][$row['period']] = $row['unit_cost'];
            }

            $lines = 0;

            foreach ($byProduct as $productId => $costs) {
                ksort($costs);
                $periods = array_keys($costs);

                $product = Product::query()->findOrFail($productId);
                Product::query()->whereKey($productId)->update(['cost_price' => $this->money($costs[end($periods)])]);

                $months = DB::table('financial_document_lines as l')
                    ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
                    ->where('l.product_id', $productId)
                    ->where('d.organization_id', $this->tenant->id())
                    ->where('d.kind', 'sale_invoice')
                    ->selectRaw(SqlDates::firstOfMonth('d.issue_date').' as month')
                    ->distinct()
                    ->pluck('month');

                foreach ($months as $month) {
                    if (isset($closed[substr($month, 0, 7)])) {
                        continue;
                    }
                    $earlier = array_filter($periods, fn (string $period): bool => $period <= $month);
                    // Do not backfill a historical invoice with a future month's factory cost.
                    if ($earlier === []) {
                        continue;
                    }
                    $chosen = end($earlier);
                    $start = CarbonImmutable::parse($month);

                    $lines += FinancialDocumentLine::query()
                        ->where('product_id', $productId)
                        ->where(fn ($query) => $query->whereNull('unit_snapshot')
                            ->orWhere('unit_snapshot', '')->orWhere('unit_snapshot', $product->unit))
                        ->whereIn('financial_document_id', DB::table('financial_documents')
                            ->where('kind', 'sale_invoice')
                            ->where('organization_id', $this->tenant->id())
                            ->where('issue_date', '>=', $start->toDateString())->where('issue_date', '<', $start->addMonth()->toDateString())
                            ->select('id'))
                        ->update(['cost_price_snapshot' => $this->money($costs[$chosen])]);
                }
            }

            return ['periods' => count($rows), 'products' => count($byProduct), 'lines' => $lines];
        });
    }

    /** @return array<string, float> */
    private function monthlyWages(): array
    {
        return DB::table('staff_entries')
            ->where('organization_id', $this->tenant->id())
            ->whereIn('kind', ['work', 'overtime', 'bonus', 'allowance', 'monthly_allowance', 'deduction'])
            ->whereNull('deleted_at')
            ->selectRaw(SqlDates::yearMonth('occurred_on').' as month, sum(amount) as total')
            ->groupBy('month')
            ->pluck('total', 'month')
            ->map(fn ($total): float => (float) $total)
            ->all();
    }

    /** @return array<string, float> */
    private function monthlyExpenses(): array
    {
        return DB::table('cash_movements')
            ->where('organization_id', $this->tenant->id())
            ->where('direction', 'outgoing')
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where(fn ($query) => $query->where('method', '!=', 'check')->orWhere('check_status', 'cleared'))
            ->whereIn('category', self::EXPENSE_CATEGORIES)
            ->selectRaw(SqlDates::yearMonth('movement_date').' as month, sum(amount) as total')
            ->groupBy('month')
            ->pluck('total', 'month')
            ->map(fn ($total): float => (float) $total)
            ->all();
    }

    /** @return array<string, array<int, float>> */
    private function monthlyProduction(): array
    {
        $production = [];

        $rows = DB::table('production_run_outputs as o')
            ->join('production_runs as r', 'r.id', '=', 'o.production_run_id')
            ->where('o.organization_id', $this->tenant->id())
            ->whereNull('r.deleted_at')
            ->whereNull('o.reversed_at')
            ->whereIn('r.status', ['posted', 'partially_reversed'])
            ->selectRaw(SqlDates::yearMonth('r.occurred_on').' as month, o.product_id, sum(o.quantity) as quantity')
            ->groupBy('month', 'o.product_id')
            ->orderBy('month')
            ->get();

        foreach ($rows as $row) {
            $production[$row->month][(int) $row->product_id] = (float) $row->quantity;
        }

        return $production;
    }

    private function money(float|string $value): string
    {
        return number_format((float) $value, 4, '.', '');
    }
}
