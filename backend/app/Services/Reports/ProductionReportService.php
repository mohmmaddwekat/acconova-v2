<?php

namespace App\Services\Reports;

use App\Support\SqlDates;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What was produced in a period and what it consumed: totals, per finished product, per raw material and per month.
 * Only posted runs count; reversed outputs are left out. Material cost uses each material's current cost price.
 */
class ProductionReportService
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array<string, mixed>
     */
    public function forRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $outputs = fn (): Builder => DB::table('production_run_outputs as o')
            ->join('production_runs as r', 'r.id', '=', 'o.production_run_id')
            ->where('o.organization_id', $this->tenant->id())
            ->whereNull('r.deleted_at')
            ->whereNull('o.reversed_at')
            ->whereIn('r.status', ['posted', 'partially_reversed'])
            ->whereBetween('r.occurred_on', [$from->toDateString(), $to->toDateString()]);

        $materials = fn (): Builder => $outputs()
            ->join('production_run_materials as m', 'm.production_run_output_id', '=', 'o.id')
            ->join('products as rm', 'rm.id', '=', 'm.raw_material_id');

        $produced = $outputs()
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->groupBy('o.product_id', 'p.name', 'p.unit')
            ->selectRaw('o.product_id as id, p.name, p.unit, sum(o.quantity) as quantity, count(distinct r.id) as runs')
            ->get();

        $cost = $materials()
            ->groupBy('o.product_id')
            ->selectRaw('o.product_id as id, sum(m.actual_quantity * coalesce(rm.cost_price, 0)) as cost')
            ->pluck('cost', 'id');

        $products = $produced->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'unit' => $row->unit,
            'quantity' => round((float) $row->quantity, 2),
            'runs' => (int) $row->runs,
            'material_cost' => round((float) ($cost[$row->id] ?? 0), 2),
            'unit_cost' => (float) $row->quantity > 0 ? round((float) ($cost[$row->id] ?? 0) / (float) $row->quantity, 4) : 0.0,
        ])->sortByDesc('quantity')->values();

        $consumed = $materials()
            ->groupBy('m.raw_material_id', 'rm.name', 'rm.unit')
            ->selectRaw('m.raw_material_id as id, rm.name, rm.unit, sum(m.actual_quantity) as quantity, sum(m.actual_quantity * coalesce(rm.cost_price, 0)) as cost')
            ->get()
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name, 'unit' => $row->unit, 'quantity' => round((float) $row->quantity, 2), 'cost' => round((float) $row->cost, 2)])
            ->sortByDesc('cost')->values();

        $monthOutputs = $outputs()
            ->groupByRaw(SqlDates::yearMonth('r.occurred_on'))
            ->selectRaw(SqlDates::yearMonth('r.occurred_on').' as month, sum(o.quantity) as quantity, count(distinct r.id) as runs')
            ->get()->keyBy('month');
        $monthCost = $materials()
            ->groupByRaw(SqlDates::yearMonth('r.occurred_on'))
            ->selectRaw(SqlDates::yearMonth('r.occurred_on').' as month, sum(m.actual_quantity * coalesce(rm.cost_price, 0)) as cost')
            ->pluck('cost', 'month');

        $months = $monthOutputs->map(fn (object $row, string $month): array => [
            'month' => $month,
            'runs' => (int) $row->runs,
            'quantity' => round((float) $row->quantity, 2),
            'material_cost' => round((float) ($monthCost[$month] ?? 0), 2),
        ])->sortKeys()->values();

        $quantity = round((float) $products->sum('quantity'), 2);
        $materialCost = round((float) $products->sum('material_cost'), 2);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => [
                'runs' => (int) $outputs()->distinct()->count('r.id'),
                'quantity' => $quantity,
                'material_cost' => $materialCost,
                'unit_cost' => $quantity > 0 ? round($materialCost / $quantity, 4) : 0.0,
                'products' => $products->count(),
            ],
            'products' => $products->all(),
            'materials' => $consumed->all(),
            'months' => $months->all(),
        ];
    }
}
