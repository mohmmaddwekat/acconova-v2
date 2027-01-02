<?php

namespace App\Services\Reports;

use App\Models\ProductionCostPeriod;
use App\Support\MeasurementUnits;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The monthly income statement: what was sold, what the goods cost, what running the business cost, what is left.
 *
 *   revenue            sales invoices (ex tax), by invoice date
 * - discounts after    discounts given to customers after the sale (difference entries and discounts on an invoice)
 * - cost of goods      materials only, so wages and bills are not counted a second time below
 * = gross profit
 * - running expenses   paid outgoing cash by category (rent, utilities, shipping…)
 * - wages              earned by the staff in the month (work, overtime, bonuses, allowances, less deductions)
 * = net profit
 */
class IncomeStatementService
{
    /** Invoice states that count as sales (drafts, voided and superseded corrections do not). */
    public const LIVE_STATUSES = ['issued', 'partially_paid', 'paid', 'overpaid'];

    /**
     * Outgoing cash categories that are the cost of running the business. Supplier payments, raw materials and goods
     * for resale are already in the cost of goods; tax, assets, funding and owner withdrawals are not expenses.
     */
    public const EXPENSE_CATEGORIES = [
        'operating_expense',
        'rent',
        'utilities',
        'shipping_customs',
        'maintenance',
        'marketing',
        'government_fee',
        'other_expense',
    ];

    private const WAGE_KINDS = ['work', 'overtime', 'bonus', 'allowance', 'monthly_allowance', 'deduction'];

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     months: array<string, array<string, mixed>>,
     *     totals: array<string, mixed>,
     *     notes: array<string, mixed>
     * }
     */
    public function forRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $currency = app(LegacyReportCurrencyGuard::class)->assertCurrentCurrency();
        $months = [];
        $missingCosts = 0;
        $gaps = [];
        $knownCost = 0.0;
        $costSources = ['production_materials' => 0.0, 'invoice_snapshot' => 0.0, 'factory_snapshot' => 0.0, 'correction' => 0.0];

        for ($month = $from->startOfMonth(); $month->lte($to); $month = $month->addMonth()) {
            $months[$month->format('Y-m')] = $this->emptyMonth();
        }

        $postedReturns = $this->returnedLines($from, $to);
        $returns = $postedReturns ?? [];
        $lines = app(ReportCostCorrections::class)->apply([...$this->saleLines($from, $to), ...$returns], $from, $to, $currency);
        $costs = $this->materialCosts($lines);

        foreach ($lines as $line) {
            $key = $line['month'];

            if (! isset($months[$key])) {
                continue;
            }

            $months[$key]['revenue'] += $line['revenue'];
            $unitCost = $this->unitCost($line, $costs);
            if ($unitCost === null && $line['missing_cost_count'] > 0) {
                $missingCosts += $line['missing_cost_count'];
                $gaps[] = $line;
                $months[$key]['cost_of_goods'] = null;

                continue;
            }
            $cost = $unitCost === null ? $line['snapshot_cost'] : $unitCost * $line['quantity'];
            $knownCost += $cost;
            $source = $unitCost !== null ? 'production_materials' : (($line['corrected_cost'] ?? false) ? 'correction'
                : (isset($costs['factory_products'][$line['product_id']]) ? 'factory_snapshot' : 'invoice_snapshot'));
            $costSources[$source] += $cost;
            if ($months[$key]['cost_of_goods'] !== null) {
                $months[$key]['cost_of_goods'] += $cost;
            }
        }

        foreach ($this->expenses($from, $to) as $row) {
            if (! isset($months[$row->month])) {
                continue;
            }

            $months[$row->month]['expenses'][$row->category] = round((float) $row->total, 2);
            $months[$row->month]['expenses_total'] += (float) $row->total;
        }

        $depreciation = DB::table('ledger_entries as e')->join('ledger_lines as l', 'l.entry_id', '=', 'e.id')
            ->where('e.organization_id', $this->tenant->id())->where('e.currency', $currency)
            ->where('e.source_type', 'depreciation')->where('l.account_code', '5100')
            ->where('e.entry_date', '>=', $from->toDateString())->where('e.entry_date', '<', $to->addDay()->toDateString())
            ->selectRaw('substr(e.entry_date, 1, 7) as month, sum(l.debit - l.credit) as amount')->groupBy('month')->get();
        foreach ($depreciation as $item) {
            $months[$item->month]['expenses']['depreciation'] = (float) $item->amount;
            $months[$item->month]['expenses_total'] += (float) $item->amount;
        }

        $otherAdjustments = ['customer_extra' => 0.0, 'supplier_discount' => 0.0, 'supplier_extra' => 0.0];

        foreach ($this->adjustments($from, $to) as $row) {
            $amount = (float) $row->total;

            if ($row->side === 'customer' && $row->direction === 'we_owe') {
                if (isset($months[$row->month])) {
                    $months[$row->month]['sales_discounts'] += $amount;
                }
            } elseif ($row->side === 'customer') {
                $otherAdjustments['customer_extra'] += $amount;
            } elseif ($row->direction === 'owed_to_us') {
                $otherAdjustments['supplier_discount'] += $amount;
            } else {
                $otherAdjustments['supplier_extra'] += $amount;
            }
        }

        foreach ($this->wages($from, $to) as $row) {
            if (isset($months[$row->month])) {
                $months[$row->month]['wages'] += (float) $row->total;
            }
        }

        $totals = $this->emptyMonth();

        foreach ($months as $key => $row) {
            $row['gross_profit'] = $row['cost_of_goods'] === null ? null : $row['revenue'] - $row['sales_discounts'] - $row['cost_of_goods'];
            $row['net_profit'] = $row['gross_profit'] === null ? null : $row['gross_profit'] - $row['expenses_total'] - $row['wages'];
            $months[$key] = $this->rounded($row);

            $totals['revenue'] += $row['revenue'];
            $totals['sales_discounts'] += $row['sales_discounts'];
            $totals['cost_of_goods'] = $totals['cost_of_goods'] === null || $row['cost_of_goods'] === null ? null : $totals['cost_of_goods'] + $row['cost_of_goods'];
            $totals['expenses_total'] += $row['expenses_total'];
            $totals['wages'] += $row['wages'];

            foreach ($row['expenses'] as $category => $amount) {
                $totals['expenses'][$category] = ($totals['expenses'][$category] ?? 0.0) + $amount;
            }
        }

        $totals['gross_profit'] = $totals['cost_of_goods'] === null ? null : $totals['revenue'] - $totals['sales_discounts'] - $totals['cost_of_goods'];
        $totals['net_profit'] = $totals['gross_profit'] === null ? null : $totals['gross_profit'] - $totals['expenses_total'] - $totals['wages'];

        $statement = [
            'currency' => $currency,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'months' => $months,
            'totals' => $this->rounded($totals),
            'estimate' => $gaps ? $this->profitEstimate($gaps, $knownCost, $totals, $currency) : null,
            'notes' => [
                'returns' => round(-array_sum(array_column($returns, 'revenue')), 2),
                'return_posting_available' => $postedReturns !== null,
                'other_adjustments' => array_map(fn (float $amount): float => round($amount, 2), $otherAdjustments),
                'lines_without_cost' => $missingCosts,
                'cost_sources' => array_map(fn (float $amount): float => round($amount, 2), $costSources),
            ],
        ];

        return [...$statement, 'profit_preview' => ProfitPreview::forStatement($statement)];
    }

    /**
     * Profit by product or by customer over a range, best first: what was sold, what its materials cost, and for a
     * customer the discounts given after the sale.
     *
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     totals: array<string, float|null>,
     *     lines_without_cost: int
     * }
     */
    public function profitBy(string $dimension, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $currency = app(LegacyReportCurrencyGuard::class)->assertCurrentCurrency();
        $byCustomer = $dimension === 'customer';

        $query = DB::table('financial_document_lines as l')
            ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'sale_invoice')
            ->whereIn('d.status', self::LIVE_STATUSES)
            ->where('d.issue_date', '>=', $from->toDateString())
            ->where('d.issue_date', '<', $to->addDay()->toDateString());

        $rows = $query
            ->selectRaw('d.id as invoice_id')
            ->groupBy('d.id')
            ->selectRaw('max(d.issue_date) as sale_date, case when l.quantity <> 0 and coalesce(l.cost_price_snapshot, 0) <= 0 then l.id end as gap_id')
            ->groupBy('gap_id')
            ->selectRaw('substr(d.issue_date, 1, 7) as month, coalesce(l.product_id, 0) as product_id, coalesce(d.party_id, 0) as party_id, sum(l.line_subtotal - l.line_discount) as revenue, sum(l.quantity) as quantity, sum(l.quantity * coalesce(l.cost_price_snapshot, 0)) as snapshot_cost, l.unit_snapshot as unit_snapshot, sum(case when l.quantity <> 0 and coalesce(l.cost_price_snapshot, 0) <= 0 then 1 else 0 end) as missing_cost_count')
            ->groupBy('month', 'product_id', 'party_id', 'unit_snapshot')
            ->get()
            ->map(fn ($row): array => [
                'month' => (string) $row->month,
                'product_id' => (int) $row->product_id,
                'party_id' => (int) $row->party_id,
                'invoice_id' => (int) $row->invoice_id,
                'reference' => $row->gap_id ? 'sale:'.$row->gap_id : null,
                'date' => substr($row->sale_date, 0, 10),
                'revenue' => (float) $row->revenue,
                'quantity' => (float) $row->quantity,
                'snapshot_cost' => (float) $row->snapshot_cost,
                'unit' => (string) $row->unit_snapshot,
                'missing_cost_count' => (int) $row->missing_cost_count,
            ])
            ->all();

        $rows = app(ReportCostCorrections::class)->apply([...$rows, ...($this->returnedLines($from, $to) ?? [])], $from, $to, $currency);
        $orders = collect();
        if ($dimension === 'order') {
            $orders = DB::table('trade_document_conversions as c')->join('trade_documents as o', 'o.id', '=', 'c.trade_document_id')
                ->where('c.organization_id', $this->tenant->id())->where('o.organization_id', $this->tenant->id())
                ->where('o.kind', 'sales_order')->whereIntegerInRaw('c.financial_document_id', array_column($rows, 'invoice_id'))
                ->get(['o.id', 'o.number', 'c.financial_document_id'])->keyBy('financial_document_id');
            $rows = array_filter($rows, fn ($row) => $orders->has($row['invoice_id']));
        }
        $unitCosts = $this->materialCosts($rows);
        $grouped = [];
        $withoutCost = 0;

        foreach ($rows as $row) {
            $key = match ($dimension) {
                'customer' => $row['party_id'],
                'order' => $orders[$row['invoice_id']]->id,
                default => $row['product_id'],
            };
            $unitCost = $this->unitCost($row, $unitCosts);
            $missing = $unitCost === null && $row['missing_cost_count'] > 0;
            $cost = $missing ? null : ($unitCost !== null ? $unitCost * $row['quantity'] : $row['snapshot_cost']);
            if ($missing) {
                $withoutCost += $row['missing_cost_count'];
            }

            $fullUnit = $unitCost === null ? null : ($unitCosts['full'][$row['month']][$row['product_id']] ?? null);
            $grouped[$key] ??= ['id' => $key, 'production_cost' => 0.0, 'quantity' => 0.0, 'units' => [], 'revenue' => 0.0, 'cost' => 0.0, 'discounts' => 0.0];
            $grouped[$key]['production_cost'] = $fullUnit === null || $grouped[$key]['production_cost'] === null
                ? null : $grouped[$key]['production_cost'] + $fullUnit * $row['quantity'];
            $grouped[$key]['quantity'] += $row['quantity'];
            $grouped[$key]['units'][$row['unit']] = true;
            $grouped[$key]['revenue'] += $row['revenue'];
            $grouped[$key]['cost'] = $grouped[$key]['cost'] === null || $cost === null ? null : $grouped[$key]['cost'] + $cost;
        }

        if ($byCustomer) {
            $discounts = DB::table('party_adjustments')
                ->where('organization_id', $this->tenant->id())
                ->where('status', 'posted')
                ->whereNull('offset_group')->whereNull('return_request_id')
                ->where('side', 'customer')
                ->where('direction', 'we_owe')
                ->where('adjustment_date', '>=', $from->toDateString())
                ->where('adjustment_date', '<', $to->addDay()->toDateString())
                ->selectRaw('party_id, sum(amount) as total')
                ->groupBy('party_id')
                ->pluck('total', 'party_id');

            foreach ($discounts as $partyId => $total) {
                if (isset($grouped[(int) $partyId])) {
                    $grouped[(int) $partyId]['discounts'] = (float) $total;
                }
            }
        }

        $names = $byCustomer
            ? DB::table('parties')->where('organization_id', $this->tenant->id())->whereIn('id', array_keys($grouped))->get(['id', 'name', 'company_name'])
                ->mapWithKeys(fn ($party): array => [(int) $party->id => $party->company_name ?: $party->name])
            : DB::table('products')->where('organization_id', $this->tenant->id())->whereIn('id', array_keys($grouped))->pluck('name', 'id');

        if ($dimension === 'order') {
            $names = $orders->pluck('number', 'id');
        }
        $totals = ['quantity' => null, 'revenue' => 0.0, 'cost' => 0.0, 'discounts' => 0.0, 'profit' => 0.0];
        $result = [];

        foreach ($grouped as $key => $row) {
            $profit = $row['cost'] === null ? null : $row['revenue'] - $row['discounts'] - $row['cost'];

            foreach (['revenue', 'cost', 'discounts'] as $field) {
                $totals[$field] = $totals[$field] === null || $row[$field] === null ? null : $totals[$field] + $row[$field];
            }

            $totals['profit'] = $totals['profit'] === null || $profit === null ? null : $totals['profit'] + $profit;
            $unit = $dimension === 'product' && count($row['units']) === 1 ? (string) array_key_first($row['units']) : '';
            $result[] = [
                'id' => $key,
                'name' => (string) ($names[$key] ?? ''),
                'quantity' => $unit === '' ? null : round($row['quantity'], 2),
                'unit' => $unit ?: null,
                'revenue' => round($row['revenue'], 2),
                'discounts' => round($row['discounts'], 2),
                'cost' => $row['cost'] === null ? null : round($row['cost'], 2),
                'production_cost' => $row['production_cost'] === null ? null : round($row['production_cost'], 2),
                'production_profit' => $row['production_cost'] === null ? null : round($row['revenue'] - $row['discounts'] - $row['production_cost'], 2),
                'profit' => $profit === null ? null : round($profit, 2),
                'margin' => $profit !== null && $row['revenue'] > 0 ? round($profit / $row['revenue'] * 100, 1) : null,
            ];
        }

        usort($result, fn (array $a, array $b): int => ($b['profit'] ?? -INF) <=> ($a['profit'] ?? -INF));

        return [
            'currency' => $currency,
            'rows' => $result,
            'totals' => array_map(fn (?float $value): ?float => $value === null ? null : round($value, 2), $totals),
            'lines_without_cost' => $withoutCost,
        ];
    }

    /** @return array<string, mixed> */
    private function emptyMonth(): array
    {
        return [
            'revenue' => 0.0,
            'sales_discounts' => 0.0,
            'cost_of_goods' => 0.0,
            'gross_profit' => 0.0,
            'expenses' => [],
            'expenses_total' => 0.0,
            'wages' => 0.0,
            'net_profit' => 0.0,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function rounded(array $row): array
    {
        foreach (['revenue', 'sales_discounts', 'cost_of_goods', 'gross_profit', 'expenses_total', 'wages', 'net_profit'] as $key) {
            $row[$key] = $row[$key] === null ? null : round((float) $row[$key], 2);
        }

        $row['expenses'] = array_map(fn ($amount): float => round((float) $amount, 2), $row['expenses']);

        return $row;
    }

    /** @return list<array{month: string, product_id: int, revenue: float, quantity: float, snapshot_cost: float}> */
    private function saleLines(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('financial_document_lines as l')
            ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'sale_invoice')
            ->whereIn('d.status', self::LIVE_STATUSES)
            ->where('d.issue_date', '>=', $from->toDateString())
            ->where('d.issue_date', '<', $to->addDay()->toDateString())
            ->selectRaw('substr(d.issue_date, 1, 7) as month, coalesce(l.product_id, 0) as product_id, sum(l.line_subtotal - l.line_discount) as revenue, sum(l.quantity) as quantity, sum(l.quantity * coalesce(l.cost_price_snapshot, 0)) as snapshot_cost, l.unit_snapshot as unit_snapshot, sum(case when l.quantity <> 0 and coalesce(l.cost_price_snapshot, 0) <= 0 then 1 else 0 end) as missing_cost_count')
            // Keep unresolved lines separate even when another invoice has a known cost.
            ->selectRaw('max(d.issue_date) as sale_date')
            ->selectRaw('case when l.quantity <> 0 and coalesce(l.cost_price_snapshot, 0) <= 0 then l.id end as gap_id, max(d.number) as invoice_number, max(l.description) as description')
            ->groupBy('month', 'product_id', 'unit_snapshot', 'gap_id')
            ->get()
            ->map(fn ($row): array => [
                'number' => $row->invoice_number,
                'reference' => $row->gap_id ? 'sale:'.$row->gap_id : null,
                'date' => substr($row->sale_date, 0, 10),
                'description' => $row->description,
                'month' => (string) $row->month,
                'product_id' => (int) $row->product_id,
                'revenue' => (float) $row->revenue,
                'quantity' => (float) $row->quantity,
                'snapshot_cost' => (float) $row->snapshot_cost,
                'unit' => (string) $row->unit_snapshot,
                'missing_cost_count' => (int) $row->missing_cost_count,
            ])
            ->all();
    }

    private function returnedLines(CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        // Older installations have requests only, without an accounting posting date.
        if (! Schema::hasColumn('return_requests', 'posted_on')) {
            return null;
        }
        $returns = DB::table('return_requests')->where('organization_id', $this->tenant->id())
            ->where('kind', 'sale_return')->where('status', 'completed')
            ->whereBetween('posted_on', [$from->toDateString(), $to->toDateString()])->get();
        $lines = [];
        foreach ($returns as $return) {
            foreach (json_decode($return->items, true, flags: JSON_THROW_ON_ERROR) as $index => $item) {
                $lines[] = [
                    'reference' => 'return:'.$return->id.':'.$index,
                    'date' => substr($return->posted_on, 0, 10),
                    'invoice_id' => (int) $return->financial_document_id,
                    'number' => 'R-'.$return->id, 'month' => substr($return->posted_on, 0, 7),
                    'party_id' => (int) $return->party_id, 'product_id' => (int) $item['product_id'],
                    'unit' => (string) $item['unit'], 'quantity' => -(float) $item['quantity'],
                    'revenue' => (float) $item['tax'] - (float) $item['amount'],
                    'snapshot_cost' => -(float) $item['quantity'] * (float) $item['cost'],
                    'missing_cost_count' => (float) $item['cost'] <= 0 ? 1 : 0,
                ];
            }
        }

        return $lines;
    }

    private function profitEstimate(array $gaps, float $knownCost, array $totals, string $currency): array
    {
        $products = DB::table('products')->where('organization_id', $this->tenant->id())
            ->whereIn('id', array_unique(array_column($gaps, 'product_id')))
            ->get(['id', 'unit', 'name', 'cost_price'])->keyBy('id');
        $periods = ProductionCostPeriod::query()->whereIn('product_id', $products->keys())
            ->orderBy('period')->get()->groupBy('product_id');
        $suggestions = app(MissingCostSuggestions::class);
        $recipes = $suggestions->recipePrices($products->keys()->all());
        $resale = $products->reject(fn ($product) => $periods->has($product->id) || array_key_exists($product->id, $recipes));
        $dates = array_column($gaps, 'date');
        $previous = $dates ? $suggestions->previousCosts($resale->keys()->all(), $currency, max($dates)) : [];
        $items = [];
        foreach ($gaps as $gap) {
            $product = $products->get($gap['product_id']);
            $unit = $gap['unit'] ?: ($product->unit ?? '');
            $history = $periods->get($gap['product_id']);
            $period = $history?->first(fn ($row) => $row->material_unit_cost > 0);
            // Factory product prices can include payroll and utilities already expensed.
            $price = null;
            $invoice = null;
            if (! $product) {
                $source = 'unlinked';
            } elseif (! MissingCostSuggestions::sameUnit($unit, (string) $product->unit)) {
                $source = 'unit_mismatch';
            } elseif ($period) {
                $price = (float) $period->material_unit_cost;
                $source = 'production';
            } elseif (array_key_exists($product->id, $recipes)) {
                $price = $recipes[$product->id];
                $source = $price ? 'recipe' : 'incomplete_recipe';
            } elseif ($history) {
                $source = 'missing_materials';
            } else {
                $source = 'missing_cost';
                foreach ($previous[$product->id][MeasurementUnits::normalizeUnit($unit)] ?? [] as $date => $snapshot) {
                    if ($date < ($gap['date'] ?? '')) {
                        $price = $snapshot['price'];
                        $invoice = $snapshot['number'];
                        $source = 'previous_invoice';
                        break;
                    }
                }
                if ($price === null && $product->cost_price > 0) {
                    $price = (float) $product->cost_price;
                    $source = 'product';
                }
            }
            $items[] = [
                'reference' => $gap['reference'],
                'fingerprint' => ReportCostCorrections::fingerprint($gap),
                'date' => $gap['date'],
                'source' => $source, 'source_invoice' => $invoice, 'product_unit' => $product?->unit,
                'material_period' => $price ? $period?->period->format('Y-m') : null,
                'month' => $gap['month'], 'number' => $gap['number'] ?? null,
                'name' => $gap['description'] ?? $product->name ?? '',
                'quantity' => $gap['quantity'], 'unit' => $unit, 'price' => $price,
            ];
        }

        return [
            'items' => $items,
            'before_missing_costs' => $totals['revenue'] - $totals['sales_discounts']
                - $knownCost - $totals['expenses_total'] - $totals['wages'],
        ];
    }

    /**
     * The materials-only unit cost of each product in the month it was sold in (the nearest earlier month with a cost,
     * never a later month). A product with no production costs (goods bought for resale) has none here and is left to its
     * recorded cost.
     *
     * @param  list<array{month: string, product_id: int, revenue: float, quantity: float, snapshot_cost: float}>  $lines
     * @return array<string, mixed> Period costs plus product units, where available
     */
    private function materialCosts(array $lines): array
    {
        $productIds = array_values(array_unique(array_filter(array_column($lines, 'product_id'))));

        if ($productIds === []) {
            return [];
        }

        $periods = $production = $full = $factoryProducts = [];

        foreach (ProductionCostPeriod::query()->whereIn('product_id', $productIds)->orderBy('period')->get() as $period) {
            $factoryProducts[$period->product_id] = true;
            if ((float) $period->material_unit_cost > 0) {
                if ((float) $period->unit_cost >= (float) $period->material_unit_cost) {
                    $production[$period->product_id][$period->period->format('Y-m')] = (float) $period->unit_cost;
                }
                $periods[(int) $period->product_id][substr($period->period->toDateString(), 0, 7)] = (float) $period->material_unit_cost;
            }
        }

        $costs = [];

        foreach ($lines as $line) {
            $available = $periods[$line['product_id']] ?? null;

            if (! $available) {
                continue;
            }

            $earlier = array_filter(array_keys($available), fn (string $month): bool => $month <= $line['month']);
            if ($earlier === []) {
                continue;
            }
            $chosen = max($earlier);

            $full[$line['month']][$line['product_id']] = $production[$line['product_id']][$chosen] ?? null;
            $costs[$line['month']][$line['product_id']] = $available[$chosen];
        }

        // The production-period cost is per product unit, not per arbitrary invoice unit.
        return ['periods' => $costs, 'full' => $full, 'factory_products' => $factoryProducts, 'units' => DB::table('products')->where('organization_id', $this->tenant->id())->whereIn('id', $productIds)->pluck('unit', 'id')->all()];
    }

    private function unitCost(array $line, array $costs): ?float
    {
        $unit = $costs['units'][$line['product_id']] ?? null;
        if ($line['unit'] !== '' && ! MissingCostSuggestions::sameUnit($line['unit'], (string) $unit)) {
            return null;
        }

        return $costs['periods'][$line['month']][$line['product_id']] ?? null;
    }

    /** @return Collection<int, object> */
    private function expenses(CarbonImmutable $from, CarbonImmutable $to)
    {
        return DB::table('cash_movements')
            ->where('organization_id', $this->tenant->id())
            ->where('direction', 'outgoing')
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where(fn ($q) => $q->where('method', '!=', 'check')->orWhere('check_status', 'cleared'))
            ->whereIn('category', self::EXPENSE_CATEGORIES)
            ->where('movement_date', '>=', $from->toDateString())
            ->where('movement_date', '<', $to->addDay()->toDateString())
            ->selectRaw('substr(movement_date, 1, 7) as month, category, sum(amount) as total')
            ->groupBy('month', 'category')
            ->get();
    }

    /**
     * Posted difference entries and invoice discounts of the range, by month, side and direction. Netting between a
     * customer and a supplier (a paired entry) only moves a balance, so it is not here.
     *
     * @return Collection<int, object>
     */
    private function adjustments(CarbonImmutable $from, CarbonImmutable $to)
    {
        return DB::table('party_adjustments')
            ->where('organization_id', $this->tenant->id())
            ->where('status', 'posted')
            ->whereNull('offset_group')->whereNull('return_request_id')
            ->where('adjustment_date', '>=', $from->toDateString())
            ->where('adjustment_date', '<', $to->addDay()->toDateString())
            ->selectRaw('substr(adjustment_date, 1, 7) as month, side, direction, sum(amount) as total')
            ->groupBy('month', 'side', 'direction')
            ->get();
    }

    /** @return Collection<int, object> */
    private function wages(CarbonImmutable $from, CarbonImmutable $to)
    {
        return DB::table('staff_entries')
            ->where('organization_id', $this->tenant->id())
            ->whereNull('deleted_at')
            ->whereIn('kind', self::WAGE_KINDS)
            ->where('occurred_on', '>=', $from->toDateString())
            ->where('occurred_on', '<', $to->addDay()->toDateString())
            ->selectRaw('substr(occurred_on, 1, 7) as month, sum(amount) as total')
            ->groupBy('month')
            ->get();
    }
}
