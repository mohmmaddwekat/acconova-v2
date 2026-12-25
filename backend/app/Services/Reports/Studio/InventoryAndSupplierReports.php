<?php

namespace App\Services\Reports\Studio;

use App\Services\Reports\IncomeStatementService;
use App\Services\Reports\PurchaseReportService;
use App\Services\Reports\SalesReportCurrency;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Studio reports on stock, production materials and suppliers.
 */
class InventoryAndSupplierReports
{
    public function inventoryMovement(Carbon $from, Carbon $to): array
    {
        $org = app(TenantContext::class)->id();
        $until = $to->copy()->addDay()->toDateString();
        $history = DB::table('stock_movements')->where('organization_id', $org)
            ->where('created_at', '<', $until)
            ->selectRaw('product_id, warehouse_id, MAX(id) as closing_id')
            ->selectRaw('MAX(CASE WHEN created_at < ? THEN id ELSE NULL END) as opening_id', [$from->toDateString()])
            ->groupBy('product_id', 'warehouse_id');
        $period = DB::table('stock_movements')
            ->where('organization_id', $org)
            ->where('created_at', '>=', $from->toDateString())->where('created_at', '<', $until)
            ->selectRaw('product_id, warehouse_id')
            ->selectRaw("SUM(CASE WHEN type = 'opening' THEN quantity ELSE 0 END) as opening_entries")
            ->selectRaw("SUM(CASE WHEN type = 'purchase' THEN quantity ELSE 0 END) as purchased")
            ->selectRaw("SUM(CASE WHEN type IN ('production_in', 'production_reversal_out') THEN quantity ELSE 0 END) as produced")
            ->selectRaw("SUM(CASE WHEN type IN ('production_out', 'production_reversal_in') THEN -quantity ELSE 0 END) as consumed")
            ->selectRaw("SUM(CASE WHEN type = 'sale' THEN -quantity ELSE 0 END) as sold")
            ->selectRaw("SUM(CASE WHEN type = 'adjustment' THEN quantity ELSE 0 END) as adjusted")
            ->selectRaw("SUM(CASE WHEN type IN ('customer_return', 'supplier_return') THEN quantity ELSE 0 END) as returned")
            ->selectRaw("SUM(CASE WHEN type IN ('transfer_in', 'transfer_out') THEN quantity ELSE 0 END) as net_transfers")
            ->selectRaw('SUM(quantity) as net_movement')
            ->groupBy('product_id', 'warehouse_id');

        $rows = DB::query()->fromSub($history, 'history')
            ->join('products as product', function ($join) use ($org): void {
                $join->on('product.id', '=', 'history.product_id')->where('product.organization_id', $org);
            })
            ->join('warehouses as warehouse', function ($join) use ($org): void {
                $join->on('warehouse.id', '=', 'history.warehouse_id')->where('warehouse.organization_id', $org);
            })
            ->join('stock_movements as closing', function ($join) use ($org): void {
                $join->on('closing.id', '=', 'history.closing_id')->where('closing.organization_id', $org);
            })
            ->leftJoin('stock_movements as opening', function ($join) use ($org): void {
                $join->on('opening.id', '=', 'history.opening_id')->where('opening.organization_id', $org);
            })
            ->leftJoinSub($period, 'period', function ($join): void {
                $join->on('period.product_id', '=', 'history.product_id')->on('period.warehouse_id', '=', 'history.warehouse_id');
            })
            ->orderBy('product.name')->orderBy('warehouse.name')
            ->get([
                'history.product_id', 'history.warehouse_id', 'product.name as product', 'warehouse.name as warehouse',
                'opening.balance_after as opening_stock', 'closing.balance_after as closing_stock',
                'period.opening_entries', 'period.purchased', 'period.produced', 'period.consumed', 'period.sold', 'period.adjusted',
                'period.returned', 'period.net_transfers', 'period.net_movement',
            ])
            ->map(function ($row): array {
                $opening = (float) ($row->opening_stock ?? 0);
                $closing = (float) $row->closing_stock;
                $net = (float) ($row->net_movement ?? 0);
                $categorized = (float) $row->opening_entries + (float) $row->purchased + (float) $row->produced
                    - (float) $row->consumed - (float) $row->sold + (float) $row->adjusted + (float) $row->returned + (float) $row->net_transfers;

                return [
                    'product_id' => (int) $row->product_id,
                    'warehouse_id' => (int) $row->warehouse_id,
                    'product' => $row->product,
                    'warehouse' => $row->warehouse,
                    'opening_stock' => $opening,
                    'opening_entries' => (float) $row->opening_entries,
                    'purchased' => (float) $row->purchased,
                    'produced' => (float) $row->produced,
                    'consumed' => (float) $row->consumed,
                    'sold' => (float) $row->sold,
                    'adjusted' => (float) $row->adjusted,
                    'returned' => (float) $row->returned,
                    'net_transfers' => (float) $row->net_transfers,
                    'unclassified_movement' => round($net - $categorized, 4),
                    'net_movement' => $net,
                    'closing_stock' => $closing,
                    'balance_difference' => round($closing - $opening - $net, 4),
                ];
            });

        return [
            'columns' => [
                'product', 'warehouse', 'opening_stock', 'opening_entries', 'purchased', 'produced', 'consumed', 'sold',
                'adjusted', 'returned', 'net_transfers', 'unclassified_movement', 'net_movement', 'closing_stock', 'balance_difference',
            ],
            'rows' => $rows,
            'meta' => ['basis' => 'recorded_stock_ledger_movement_time_and_balance_not_counted_inventory'],
        ];
    }

    public function deadStock(Carbon $asOf): array
    {
        $org = app(TenantContext::class)->id();
        $date = $asOf->copy()->startOfDay();
        $until = $date->copy()->addDay()->toDateString();
        $history = DB::table('stock_movements')->where('organization_id', $org)->where('created_at', '<', $until)
            ->selectRaw('product_id, warehouse_id, MAX(id) as latest_id')
            ->selectRaw("MAX(CASE WHEN type = 'sale' AND quantity < 0 THEN created_at ELSE NULL END) as last_sale_at")
            ->groupBy('product_id', 'warehouse_id');
        $rows = DB::query()->fromSub($history, 'history')
            ->join('stock_movements as movement', function ($join) use ($org): void {
                $join->on('movement.id', '=', 'history.latest_id')->where('movement.organization_id', $org);
            })
            ->join('products as product', function ($join) use ($org): void {
                $join->on('product.id', '=', 'history.product_id')->where('product.organization_id', $org);
            })
            ->join('warehouses as warehouse', function ($join) use ($org): void {
                $join->on('warehouse.id', '=', 'history.warehouse_id')->where('warehouse.organization_id', $org);
            })
            ->where('movement.balance_after', '>', 0)
            ->get(['product.name as product', 'warehouse.name as warehouse', 'product.unit', 'movement.balance_after as on_hand', 'history.last_sale_at'])
            ->map(function ($row) use ($date): array {
                $lastSale = $row->last_sale_at ? Carbon::parse($row->last_sale_at)->startOfDay() : null;
                $days = $lastSale ? (int) $lastSale->diffInDays($date) : null;

                return [
                    'product' => $row->product, 'warehouse' => $row->warehouse, 'unit' => $row->unit,
                    'on_hand' => (float) $row->on_hand, 'last_sale_at' => $row->last_sale_at,
                    'days_without_sale' => $days,
                    'bucket' => $days === null ? 'no_recorded_sale' : ($days >= 180 ? '180+' : ($days >= 90 ? '90+' : ($days >= 60 ? '60+' : ($days >= 30 ? '30+' : '<30')))),
                ];
            })->filter(fn (array $row): bool => $row['days_without_sale'] === null || $row['days_without_sale'] >= 30)
            ->sortByDesc(fn (array $row): int => $row['days_without_sale'] ?? PHP_INT_MAX)->values();

        return [
            'columns' => ['product', 'warehouse', 'unit', 'on_hand', 'last_sale_at', 'days_without_sale', 'bucket'],
            'rows' => $rows,
            'meta' => ['as_of' => $date->toDateString(), 'basis' => 'recorded_warehouse_balance_and_last_sale_movement_not_proof_of_inventory_age'],
        ];
    }

    public function inventoryTurnover(Carbon $from, Carbon $to): array
    {
        // Physical stock turnover by product, not monetary COGS turnover.
        // An historical cost ledger and currency-aware average inventory
        // valuation are needed before a financial ratio can be reported.
        $days = (float) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
        $rows = collect($this->inventoryMovement($from, $to)['rows'])
            ->groupBy('product_id')
            ->map(function (Collection $movements) use ($days): array {
                $opening = (float) $movements->sum('opening_stock');
                $closing = (float) $movements->sum('closing_stock');
                $sold = (float) $movements->sum('sold');
                $average = ($opening + $closing) / 2;
                $reconciled = $movements->every(fn (array $row): bool => abs($row['balance_difference']) < 0.00005);
                $turnover = $reconciled && $opening >= 0 && $closing >= 0 && $average > 0 && $sold >= 0 ? $sold / $average : null;

                return [
                    'product' => $movements->first()['product'],
                    'opening_stock' => $opening,
                    'closing_stock' => $closing,
                    'sold_quantity' => $sold,
                    'average_inventory_quantity' => $reconciled && $opening >= 0 && $closing >= 0 ? $average : null,
                    'unit_turnover' => $turnover,
                    'days_on_hand' => $turnover !== null && $turnover > 0 ? $days / $turnover : null,
                ];
            })
            ->sortByDesc('unit_turnover')
            ->values();

        return [
            'columns' => ['product', 'opening_stock', 'closing_stock', 'sold_quantity', 'average_inventory_quantity', 'unit_turnover', 'days_on_hand'],
            'rows' => $rows,
            'meta' => ['basis' => 'gross_stock_sale_units_by_product_over_opening_closing_average_not_monetary_cogs'],
        ];
    }

    public function productionMaterialVariance(Carbon $from, Carbon $to): array
    {
        $org = app(TenantContext::class)->id();
        $outputs = DB::table('production_run_outputs as output')
            ->join('production_runs as run', function ($join): void {
                $join->on('run.id', '=', 'output.production_run_id')->on('run.organization_id', '=', 'output.organization_id');
            })
            ->join('products as product', function ($join): void {
                $join->on('product.id', '=', 'output.product_id')->on('product.organization_id', '=', 'output.organization_id');
            })
            ->where('output.organization_id', $org)
            ->whereIn('run.status', ['posted', 'partially_reversed'])
            ->whereNull('run.deleted_at')->whereNull('output.reversed_at')
            ->whereNotNull('output.posted_movement_id')
            ->where('run.occurred_on', '>=', $from->toDateString())
            ->where('run.occurred_on', '<', $to->copy()->addDay()->toDateString())
            ->orderBy('run.occurred_on')->orderBy('output.id')
            ->get(['output.id', 'output.quantity', 'output.recipe_snapshot', 'run.run_number', 'run.occurred_on', 'product.name as product', 'product.unit as output_unit']);

        $materials = DB::table('production_run_materials as material')
            ->join('products as raw', function ($join): void {
                $join->on('raw.id', '=', 'material.raw_material_id')->on('raw.organization_id', '=', 'material.organization_id');
            })
            ->where('material.organization_id', $org)->whereIn('material.production_run_output_id', $outputs->pluck('id'))
            ->selectRaw('material.production_run_output_id, material.raw_material_id, raw.name, raw.unit, SUM(material.actual_quantity) as actual')
            ->groupBy('material.production_run_output_id', 'material.raw_material_id', 'raw.name', 'raw.unit')
            ->get()->groupBy('production_run_output_id');
        $catalog = DB::table('products')->where('organization_id', $org)->get(['id', 'name', 'unit'])->keyBy('id');
        $rows = [];
        $missingRecipe = 0;

        foreach ($outputs as $output) {
            $snapshot = json_decode((string) $output->recipe_snapshot, true);
            $components = is_array($snapshot) && is_array($snapshot['components'] ?? null) ? collect($snapshot['components']) : collect();
            $hasRecipe = ! empty($snapshot['recipe_id']) && $components->isNotEmpty();
            if (! $hasRecipe) {
                $missingRecipe++;
            }
            $standard = $components->filter(fn ($component): bool => is_array($component) && isset($component['raw_material_id'], $component['required_quantity'], $component['unit']))->groupBy('raw_material_id');
            $actual = $materials->get($output->id, collect())->keyBy('raw_material_id');
            $ids = $standard->keys()->merge($actual->keys())->unique();
            if ($ids->isEmpty()) {
                $ids = collect([null]);
            }

            foreach ($ids as $rawId) {
                $expected = $standard->get($rawId, collect());
                $material = $actual->get($rawId);
                $currentUnit = $material?->unit ?? $catalog->get($rawId)?->unit;
                $snapshotUnit = $expected->first()['unit'] ?? null;
                $comparable = $hasRecipe && $expected->isNotEmpty() && $currentUnit !== null && $currentUnit !== ''
                    && $snapshotUnit === $currentUnit && $expected->every(fn (array $component): bool => $component['unit'] === $currentUnit && is_numeric($component['required_quantity']));
                $suggested = $comparable ? (float) $expected->sum('required_quantity') : null;
                $used = $rawId === null ? null : (float) ($material?->actual ?? 0);
                $difference = $suggested !== null && $used !== null ? $used - $suggested : null;
                $rows[] = [
                    'run_number' => $output->run_number,
                    'occurred_on' => $output->occurred_on,
                    'product' => $output->product,
                    'output_quantity' => (float) $output->quantity,
                    'output_unit' => $output->output_unit,
                    'raw_material' => $material?->name ?? ($expected->first()['raw_material_name'] ?? $catalog->get($rawId)?->name),
                    'unit' => $currentUnit,
                    'suggested_quantity' => $suggested,
                    'actual_quantity' => $used,
                    'material_variance' => $difference,
                    'material_variance_percent' => $suggested !== null && $suggested > 0 && $difference !== null ? $difference / $suggested * 100 : null,
                    'standard_status' => $comparable ? 'comparable_snapshot' : ($hasRecipe ? 'no_comparable_material_standard' : 'missing_recipe_snapshot'),
                ];
            }
        }

        return [
            'columns' => ['run_number', 'occurred_on', 'product', 'output_quantity', 'output_unit', 'raw_material', 'unit', 'suggested_quantity', 'actual_quantity', 'material_variance', 'material_variance_percent', 'standard_status'],
            'rows' => $rows,
            'meta' => [
                'posted_outputs' => $outputs->count(),
                'outputs_without_recipe' => $missingRecipe,
                'basis' => 'recipe_snapshot_against_recorded_consumption_not_verified_waste_or_cost',
            ],
        ];
    }

    public function stockValuation(?Carbon $asOf = null, ?string $currency = null): array
    {
        $org = app(TenantContext::class)->id();
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $until = $asOf->copy()->addDay()->toDateString();
        $currency = SalesReportCurrency::resolve($currency);
        $latestMovementIds = DB::table('stock_movements')
            ->where('organization_id', $org)->where('created_at', '<', $until)
            ->selectRaw('MAX(id) as id')->groupBy('product_id', 'warehouse_id')->pluck('id');
        $baseRows = DB::table('stock_movements as movement')
            ->join('products as product', function ($join): void {
                $join->on('product.id', '=', 'movement.product_id')->on('product.organization_id', '=', 'movement.organization_id');
            })
            ->join('warehouses as warehouse', function ($join): void {
                $join->on('warehouse.id', '=', 'movement.warehouse_id')->on('warehouse.organization_id', '=', 'movement.organization_id');
            })
            ->where('movement.organization_id', $org)->whereIn('movement.id', $latestMovementIds)
            ->get(['movement.product_id', 'warehouse.name as warehouse', 'product.name as product', 'product.unit', 'movement.balance_after as on_hand']);
        $costs = DB::table('financial_document_lines as line')
            ->join('financial_documents as document', function ($join): void {
                $join->on('document.id', '=', 'line.financial_document_id')->on('document.organization_id', '=', 'line.organization_id');
            })
            ->where('document.organization_id', $org)->where('document.kind', 'purchase_invoice')->where('document.currency', $currency)
            ->whereIn('document.status', IncomeStatementService::LIVE_STATUSES)->where('document.issue_date', '<', $until)
            ->whereIn('line.product_id', $baseRows->pluck('product_id')->unique())->where('line.quantity', '>', 0)
            ->orderByDesc('document.issue_date')->orderByDesc('line.id')
            ->get(['line.product_id', 'line.unit_snapshot', 'line.quantity', 'line.line_subtotal', 'line.line_discount', 'document.issue_date'])
            ->groupBy('product_id');
        $rows = $baseRows->map(function ($row) use ($costs, $asOf, $currency): array {
            $latest = $costs->get($row->product_id, collect())->first();
            $unitKnown = is_string($row->unit) && $row->unit !== '' && $latest?->unit_snapshot === $row->unit;
            $cost = $latest && $unitKnown ? ((float) $latest->line_subtotal - (float) $latest->line_discount) / (float) $latest->quantity : null;
            $cost = $cost !== null && $cost > 0 ? $cost : null;
            $quantity = (float) $row->on_hand;

            return [
                'warehouse' => $row->warehouse, 'product' => $row->product, 'unit' => $row->unit, 'on_hand' => $quantity,
                'currency' => $currency, 'last_purchase_price' => $cost,
                'estimated_stock_value' => $cost !== null && $quantity >= 0 ? $quantity * $cost : null,
                'price_date' => $cost !== null ? $latest->issue_date : null, 'snapshot_date' => $asOf->toDateString(),
            ];
        })->sortByDesc('estimated_stock_value')->values();

        return [
            'columns' => ['warehouse', 'product', 'unit', 'on_hand', 'currency', 'last_purchase_price', 'estimated_stock_value', 'price_date', 'snapshot_date'],
            'rows' => $rows,
            'available_currencies' => app(SalesAnalysisReports::class)->documentCurrencies(),
            'meta' => [
                'currency' => $currency,
                'missing_price_rows' => $rows->filter(fn (array $row): bool => $row['estimated_stock_value'] === null)->count(),
                'valuation_method' => 'last_recorded_purchase_unit_price_net_discount_before_tax_not_carrying_value',
            ],
        ];
    }

    public function purchasePriceVariance(Carbon $from, Carbon $to, ?string $currency = null): array
    {
        $report = app(PurchaseReportService::class)->priceChanges($from->toImmutable()->startOfDay(), $to->toImmutable()->startOfDay(), $currency);

        return [
            'columns' => ['product', 'currency', 'unit', 'quantity', 'previous_price', 'current_price', 'last_price', 'variance_percent', 'price_impact'],
            'rows' => array_map(fn (array $row): array => [
                'product' => $row['name'],
                'currency' => $report['currency'],
                'unit' => $row['unit'],
                'quantity' => $row['quantity'],
                'previous_price' => $row['previous_price'],
                'current_price' => $row['price'],
                'last_price' => $row['last_price'],
                'variance_percent' => $row['change_percent'],
                'price_impact' => $row['impact'],
            ], $report['rows']),
            'available_currencies' => $report['available_currencies'],
            'meta' => [
                'currency' => $report['currency'],
                'previous_from' => $report['previous_from'],
                'previous_to' => $report['previous_to'],
                'compared_products' => $report['totals']['compared_products'],
                'linked_products' => $report['totals']['linked_products'],
            ],
        ];
    }

    public function supplierPerformance(Carbon $from, Carbon $to, ?string $currency = null): array
    {
        $report = app(PurchaseReportService::class)->suppliers($from->toImmutable()->startOfDay(), $to->toImmutable()->startOfDay(), $currency);

        return [
            'columns' => ['supplier', 'currency', 'invoices', 'purchases', 'share', 'outstanding', 'price_change_percent', 'compared_products', 'linked_products'],
            'rows' => array_map(fn (array $row): array => [
                'supplier' => $row['name'] ?: 'Unassigned',
                'currency' => $report['currency'],
                'invoices' => $row['invoices'],
                'purchases' => $row['purchases'],
                'share' => $row['share'],
                'outstanding' => $row['we_owe'],
                'price_change_percent' => $row['price_change_percent'],
                'compared_products' => $row['compared_products'],
                'linked_products' => $row['linked_products'],
            ], $report['rows']),
            'available_currencies' => $report['available_currencies'],
            'meta' => [
                'currency' => $report['currency'],
                'outstanding_basis' => 'current_open_purchase_invoices',
                'delivery_quality' => 'not_measured_by_invoice_activity',
            ],
        ];
    }

    public function supplierDeliveryQuality(Carbon $from, Carbon $to): array
    {
        $org = app(TenantContext::class)->id();
        $until = $to->copy()->addDay()->toDateString();
        $correctedLines = DB::table('purchase_receipt_events')
            ->where('organization_id', $org)->where('event_kind', 'correction')
            ->distinct()->pluck('trade_document_line_id');
        $events = DB::table('purchase_receipt_events as event')
            ->join('trade_document_lines as line', function ($join): void {
                $join->on('line.id', '=', 'event.trade_document_line_id')->on('line.organization_id', '=', 'event.organization_id');
            })
            ->join('trade_documents as document', function ($join): void {
                $join->on('document.id', '=', 'line.trade_document_id')->on('document.organization_id', '=', 'line.organization_id');
            })
            ->join('parties as party', function ($join): void {
                $join->on('party.id', '=', 'document.party_id')->on('party.organization_id', '=', 'document.organization_id');
            })
            ->where('event.organization_id', $org)->where('document.kind', 'purchase_order')
            ->where(function ($query) use ($from, $until): void {
                $query->where(function ($dated) use ($from, $until): void {
                    $dated->where('event.event_kind', 'receipt')->where('event.received_on', '>=', $from->toDateString())->where('event.received_on', '<', $until);
                })->orWhere(function ($undated) use ($from, $until): void {
                    $undated->where('event.event_kind', '!=', 'receipt')->where('event.created_at', '>=', $from->toDateString())->where('event.created_at', '<', $until);
                });
            })
            ->get([
                'event.trade_document_line_id', 'event.event_kind', 'event.received_on', 'event.expected_on_snapshot',
                'event.quality_result', 'document.party_id', 'party.company_name', 'party.name',
            ]);
        $corrected = $correctedLines->mapWithKeys(fn ($id): array => [(int) $id => true]);

        $rows = $events->groupBy('party_id')->map(function (Collection $group) use ($corrected): array {
            $receipts = $group->filter(fn ($event): bool => $event->event_kind === 'receipt' && ! $corrected->has((int) $event->trade_document_line_id));
            $withDeadline = $receipts->filter(fn ($event): bool => $event->received_on !== null && $event->expected_on_snapshot !== null);
            $onTime = $withDeadline->filter(fn ($event): bool => Carbon::parse($event->received_on)->toDateString() <= Carbon::parse($event->expected_on_snapshot)->toDateString())->count();
            $checked = $receipts->whereIn('quality_result', ['accepted', 'issue']);
            $accepted = $checked->where('quality_result', 'accepted')->count();

            return [
                'supplier' => $group->first()->company_name ?: $group->first()->name,
                'dated_receipts' => $receipts->count(),
                'receipts_with_deadline' => $withDeadline->count(),
                'on_time_receipts' => $onTime,
                'late_receipts' => $withDeadline->count() - $onTime,
                'on_time_percent' => $withDeadline->isNotEmpty() ? $onTime / $withDeadline->count() * 100 : null,
                'quality_checked' => $checked->count(),
                'quality_accepted' => $accepted,
                'quality_issues' => $checked->count() - $accepted,
                'quality_acceptance_percent' => $checked->isNotEmpty() ? $accepted / $checked->count() * 100 : null,
                'excluded_updates' => $group->count() - $receipts->count(),
            ];
        })->sortByDesc('dated_receipts')->values();

        $withoutHistory = DB::table('trade_document_lines as line')
            ->join('trade_documents as document', function ($join): void {
                $join->on('document.id', '=', 'line.trade_document_id')->on('document.organization_id', '=', 'line.organization_id');
            })
            ->where('line.organization_id', $org)->where('document.kind', 'purchase_order')
            ->where('line.fulfilled_quantity', '>', 0)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('purchase_receipt_events as event')
                    ->whereColumn('event.organization_id', 'line.organization_id')
                    ->whereColumn('event.trade_document_line_id', 'line.id');
            })->count();

        return [
            'columns' => ['supplier', 'dated_receipts', 'receipts_with_deadline', 'on_time_receipts', 'late_receipts', 'on_time_percent', 'quality_checked', 'quality_accepted', 'quality_issues', 'quality_acceptance_percent', 'excluded_updates'],
            'rows' => $rows,
            'meta' => [
                'basis' => 'receipt_event_counts_not_full_order_delivery_or_stock_posting',
                'correction_basis' => 'all_receipts_on_corrected_lines_excluded_until_reconciled',
                'current_lines_without_receipt_history' => $withoutHistory,
            ],
        ];
    }
}
