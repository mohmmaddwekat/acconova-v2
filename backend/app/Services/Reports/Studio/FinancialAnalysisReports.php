<?php

namespace App\Services\Reports\Studio;

use App\Services\Finance\LedgerReportService;
use App\Services\Reports\IncomeStatementService;
use App\Services\Reports\SalesReportCurrency;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Studio reports on financial results: period comparison, variance, profitability, aging, payment behaviour and cash conversion.
 */
class FinancialAnalysisReports
{
    public function periodComparison(
        Carbon $from,
        Carbon $to,
        string $mode = 'previous_period',
        ?string $currency = null,
    ): array {
        $currency = SalesReportCurrency::resolve($currency);
        [$currentFrom, $currentTo, $previousFrom, $previousTo] = match ($mode) {
            'previous_month' => [
                $to->copy()->startOfMonth(),
                $to->copy()->endOfDay(),
                $to->copy()->subMonthNoOverflow()->startOfMonth(),
                $to->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'previous_quarter' => [
                $to->copy()->startOfQuarter(),
                $to->copy()->endOfDay(),
                $to->copy()->subQuarter()->startOfQuarter(),
                $to->copy()->subQuarter()->endOfQuarter(),
            ],
            'ytd_previous_year' => [
                $to->copy()->startOfYear(),
                $to->copy()->endOfDay(),
                $to->copy()->subYear()->startOfYear(),
                $to->copy()->subYear()->endOfDay(),
            ],
            default => (function () use ($from, $to): array {
                $days = max(1, (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1);
                $previousTo = $from->copy()->subDay()->endOfDay();

                return [
                    $from->copy(),
                    $to->copy(),
                    $previousTo->copy()->subDays($days - 1)->startOfDay(),
                    $previousTo,
                ];
            })(),
        };

        $current = app(SalesAnalysisReports::class)->salesTotal($currentFrom, $currentTo, $currency);
        $previous = app(SalesAnalysisReports::class)->salesTotal($previousFrom, $previousTo, $currency);
        $change = $previous == 0.0
            ? null
            : (($current - $previous) / abs($previous)) * 100;

        return [
            'columns' => ['period', 'currency', 'sales', 'change_percent'],
            'available_currencies' => SalesReportCurrency::available(),
            'rows' => [
                [
                    'period' => 'Current',
                    'currency' => $currency,
                    'sales' => $current,
                    'change_percent' => $change,
                ],
                [
                    'period' => 'Previous',
                    'currency' => $currency,
                    'sales' => $previous,
                    'change_percent' => null,
                ],
            ],
            'meta' => [
                'currency' => $currency,
                'comparison_mode' => $mode,
                'current_from' => $currentFrom->toDateString(),
                'current_to' => $currentTo->toDateString(),
                'previous_from' => $previousFrom->toDateString(),
                'previous_to' => $previousTo->toDateString(),
            ],
        ];
    }

    public function varianceAnalysis(Carbon $from, Carbon $to, ?string $currency): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve($currency);
        $start = $from->copy()->startOfMonth()->toDateString();
        $until = $to->copy()->addDay()->toDateString();
        $budgets = DB::table('department_budgets as budget')
            ->join('departments as department', function ($join): void {
                $join->on('department.id', '=', 'budget.department_id')->on('department.organization_id', '=', 'budget.organization_id');
            })
            ->where('budget.organization_id', $org)->where('budget.currency', $currency)
            ->where('budget.month', '>=', $start)->where('budget.month', '<', $until)
            ->orderBy('budget.month')->orderBy('department.name')
            ->get(['budget.department_id', 'budget.month', 'budget.amount', 'department.name']);
        // This matches the existing department spending-control basis: the
        // recorded face value of outgoing vouchers, not cash cleared at bank
        // or accounting expenses. Include pending commitments but not bounced,
        // cancelled, reversed, draft or reversal vouchers.
        $spending = DB::table('cash_movements')
            ->where('organization_id', $org)->where('currency', $currency)
            ->where('direction', 'outgoing')->where('status', 'posted')->whereNull('reversal_of_id')
            ->where('movement_date', '>=', $start)->where('movement_date', '<', $until)
            ->where(function ($query): void {
                $query->where('method', '!=', 'check')->orWhereNull('check_status')->orWhereNotIn('check_status', ['bounced', 'cancelled']);
            })
            ->selectRaw('department_id, substr(movement_date, 1, 7) as period, SUM(amount) as total')
            ->groupBy('department_id')->groupByRaw('substr(movement_date, 1, 7)')
            ->get()->keyBy(fn ($row): string => $row->department_id.':'.$row->period);
        $rows = $budgets->map(function ($budget) use ($spending, $to, $currency): array {
            $month = Carbon::parse($budget->month)->startOfMonth();
            $end = $month->copy()->endOfMonth();
            $through = $end->lt($to) ? $end : $to;
            $value = (float) $budget->amount;
            $actual = (float) ($spending->get($budget->department_id.':'.$month->format('Y-m'))->total ?? 0);

            return [
                'department' => $budget->name,
                'period' => $month->format('Y-m'),
                'period_from' => $month->toDateString(),
                'period_to' => $through->toDateString(),
                'currency' => $currency,
                'monthly_budget' => $value,
                'recorded_outgoing' => $actual,
                'unused_budget_before_other_commitments' => $value - $actual,
                'budget_usage_percent' => $value > 0 ? $actual / $value * 100 : null,
            ];
        });
        $currencies = DB::table('department_budgets')->where('organization_id', $org)->distinct()->pluck('currency')
            ->push(SalesReportCurrency::resolve(null))->filter(fn ($code): bool => is_string($code) && preg_match('/^[A-Z]{3}$/D', $code) === 1)
            ->unique()->sort()->values()->all();

        return [
            'columns' => ['department', 'period', 'period_from', 'period_to', 'currency', 'monthly_budget', 'recorded_outgoing', 'unused_budget_before_other_commitments', 'budget_usage_percent'],
            'rows' => $rows,
            'available_currencies' => $currencies,
            'meta' => [
                'currency' => $currency,
                'basis' => 'monthly_budget_against_recorded_outgoing_voucher_face_value_not_actual_cash',
                'coverage' => 'each_selected_month_starts_at_first_day_excludes_unbudgeted_departments_and_open_orders',
            ],
        ];
    }

    public function profitability(Carbon $from, Carbon $to, string $dimension): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve(null);
        $dimensionSql = match ($dimension) {
            'product' => "COALESCE(product.name, line.description, 'Unassigned')",
            'employee' => "COALESCE(employee.name, 'Unassigned')",
            'branch' => "COALESCE(doc.branch_label, 'Unassigned')",
            'warehouse' => "COALESCE(warehouse.name, 'Unassigned')",
            'month' => 'substr(doc.issue_date, 1, 7)',
            default => "COALESCE(party.company_name, party.name, 'Unassigned')",
        };
        $dimensionId = match ($dimension) {
            'product' => 'line.product_id',
            'employee' => 'doc.created_by',
            'warehouse' => 'line.warehouse_id',
            'branch', 'month' => $dimensionSql,
            default => 'doc.party_id',
        };

        $rows = DB::table('financial_document_lines as line')
            ->join('financial_documents as doc', function ($join): void {
                $join->on('doc.id', '=', 'line.financial_document_id')->on('doc.organization_id', '=', 'line.organization_id');
            })
            ->leftJoin('products as product', function ($join): void {
                $join->on('product.id', '=', 'line.product_id')->on('product.organization_id', '=', 'line.organization_id');
            })
            ->leftJoin('parties as party', function ($join): void {
                $join->on('party.id', '=', 'doc.party_id')->on('party.organization_id', '=', 'doc.organization_id');
            })
            ->leftJoin('users as employee', 'employee.id', '=', 'doc.created_by')
            ->leftJoin('warehouses as warehouse', function ($join): void {
                $join->on('warehouse.id', '=', 'line.warehouse_id')->on('warehouse.organization_id', '=', 'line.organization_id');
            })
            ->where('line.organization_id', $org)
            ->where('doc.currency', $currency)
            ->whereIn('doc.kind', ['sale_invoice', 'sale_credit_note'])
            ->whereIn('doc.status', IncomeStatementService::LIVE_STATUSES)
            ->where('doc.issue_date', '>=', $from->toDateString())
            ->where('doc.issue_date', '<', $to->copy()->addDay()->toDateString())
            ->selectRaw("$dimensionSql as dimension, $dimensionId as dimension_id")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_invoice' THEN line.line_subtotal - line.line_discount ELSE 0 END) as revenue")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_credit_note' THEN line.line_subtotal - line.line_discount ELSE 0 END) as return_amount")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_invoice' THEN line.line_discount ELSE 0 END) as discounts")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_invoice' THEN COALESCE(line.cost_price_snapshot, 0) * line.quantity ELSE 0 END) as cost")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_invoice' AND line.quantity <> 0 AND COALESCE(line.cost_price_snapshot, 0) <= 0 THEN 1 ELSE 0 END) as missing_costs")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_credit_note' THEN 1 ELSE 0 END) as return_lines")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_invoice' THEN line.quantity ELSE 0 END) as quantity")
            ->selectRaw("SUM(CASE WHEN doc.kind = 'sale_credit_note' THEN line.quantity ELSE 0 END) as return_quantity")
            ->selectRaw('COUNT(DISTINCT line.product_id) as products, COUNT(DISTINCT line.unit_snapshot) as units')
            ->selectRaw("SUM(CASE WHEN line.product_id IS NULL OR line.unit_snapshot IS NULL OR line.unit_snapshot = '' THEN 1 ELSE 0 END) as unknown_units")
            ->selectRaw('MIN(line.unit_snapshot) as unit')
            ->groupByRaw("$dimensionSql, $dimensionId")
            ->orderByDesc('revenue')
            ->get()
            ->map(function ($row): array {
                $revenue = (float) $row->revenue;
                $returnAmount = (float) $row->return_amount;
                $netRevenue = $revenue - $returnAmount;
                // A credit can be a price adjustment rather than a physical return.
                // Without matching inventory cost evidence, do not infer its margin.
                $cost = (int) $row->missing_costs === 0 && (int) $row->return_lines === 0 ? (float) $row->cost : null;
                $profit = $cost === null ? null : $netRevenue - $cost;
                $comparable = (int) $row->products === 1 && (int) $row->units === 1 && (int) $row->unknown_units === 0;
                $quantity = $comparable ? (float) $row->quantity : null;

                return [
                    'dimension' => (string) $row->dimension,
                    'dimension_id' => $row->dimension_id,
                    'revenue' => $revenue,
                    'discounts' => (float) $row->discounts,
                    'returns' => $returnAmount,
                    'net_revenue' => $netRevenue,
                    'return_quantity' => $comparable ? (float) $row->return_quantity : null,
                    'cost' => $cost,
                    'gross_profit' => $profit,
                    'margin_percent' => $profit !== null && $netRevenue > 0 ? ($profit / $netRevenue) * 100 : null,
                    'missing_costs' => (int) $row->missing_costs,
                    'return_lines' => (int) $row->return_lines,
                    'unit' => $comparable ? $row->unit : null,
                    'quantity' => $quantity,
                    'average_selling_price' => $quantity !== null && $quantity > 0 ? $revenue / $quantity : null,
                ];
            })->values();

        return [
            'columns' => ['dimension', 'revenue', 'discounts', 'returns', 'net_revenue', 'cost', 'gross_profit', 'margin_percent', 'missing_costs', 'unit', 'quantity', 'average_selling_price'],
            'rows' => $rows,
            'meta' => ['profit_basis' => 'posted_line_amounts_before_tax_and_snapshot_costs_only; margin unavailable for unknown cost or returns'],
        ];
    }

    public function marginLeakage(Carbon $from, Carbon $to): array
    {
        $base = collect($this->profitability($from, $to, 'product')['rows']);
        $rows = $base->map(function ($row) {
            $reasons = [];
            if ($row['gross_profit'] === null) {
                $reasons[] = 'Margin evidence unavailable';
            }
            if ($row['margin_percent'] !== null && $row['margin_percent'] < 10) {
                $reasons[] = 'Low margin';
            }
            if ($row['discounts'] > $row['revenue'] * 0.15) {
                $reasons[] = 'High discounts';
            }
            if ($row['cost'] !== null && $row['cost'] > $row['revenue'] * 0.8) {
                $reasons[] = 'High cost';
            }

            return [...$row, 'leakage_reasons' => implode(', ', $reasons)];
        })->filter(fn ($row) => $row['leakage_reasons'] !== '')->values();

        return ['columns' => ['dimension', 'revenue', 'cost', 'discounts', 'gross_profit', 'margin_percent', 'leakage_reasons'], 'rows' => $rows];
    }

    public function movementReport(
        Carbon $from,
        Carbon $to,
        string $kind,
    ): array {
        $org = app(TenantContext::class)->id();
        $openingDate = $from->copy()->subDay()->endOfDay();

        $opening = (float) $this
            ->historicalOutstandingDocuments(
                $kind,
                $openingDate,
            )
            ->sum('historical_balance');

        $newDocuments = (float) DB::table('financial_documents')
            ->where('organization_id', $org)
            ->where('kind', $kind)
            ->whereNotIn('status', ['draft', 'voided', 'superseded'])
            ->whereBetween('issue_date', [$from, $to])
            ->sum('total');

        $cash = (float) DB::table('cash_allocations as allocation')
            ->join(
                'cash_movements as movement',
                'movement.id',
                '=',
                'allocation.cash_movement_id',
            )
            ->join(
                'financial_documents as document',
                'document.id',
                '=',
                'allocation.financial_document_id',
            )
            ->where('allocation.organization_id', $org)
            ->where('document.kind', $kind)
            ->where('movement.status', 'posted')
            ->whereBetween('movement.movement_date', [$from, $to])
            ->sum('allocation.amount');

        $creditKind = $kind === 'sale_invoice'
            ? 'sale_credit_note'
            : 'purchase_credit_note';

        $credits = (float) DB::table('financial_documents')
            ->where('organization_id', $org)
            ->where('kind', $creditKind)
            ->whereNotIn('status', ['draft', 'voided', 'superseded'])
            ->whereBetween('issue_date', [$from, $to])
            ->sum('total');

        $closing = (float) $this
            ->historicalOutstandingDocuments(
                $kind,
                $to,
            )
            ->sum('historical_balance');

        return [
            'columns' => [
                'opening',
                'new_documents',
                'cash',
                'credits',
                'closing',
            ],
            'rows' => [[
                'opening' => $opening,
                'new_documents' => $newDocuments,
                'cash' => $cash,
                'credits' => $credits,
                'closing' => $closing,
            ]],
            'meta' => [
                'reconciled_closing' => $opening
                    + $newDocuments
                    - $cash
                    - $credits,
            ],
        ];
    }

    public function agingTrend(Carbon $from, Carbon $to): array
    {
        $cursor = $from->copy()->startOfMonth();
        $rows = [];

        while (
            $cursor <= $to
            && count($rows) < 24
        ) {
            $end = $cursor
                ->copy()
                ->endOfMonth()
                ->min($to)
                ->endOfDay();

            $buckets = [
                'current_0_30' => 0.0,
                'days_31_60' => 0.0,
                'days_61_90' => 0.0,
                'over_90' => 0.0,
            ];

            foreach (
                $this->historicalOutstandingDocuments(
                    'sale_invoice',
                    $end,
                ) as $document
            ) {
                $balance =
                    (float) $document['historical_balance'];

                if (
                    empty($document['due_date'])
                    || Carbon::parse($document['due_date'])->greaterThan($end)
                ) {
                    $buckets['current_0_30'] += $balance;

                    continue;
                }

                $overdueDays =
                    Carbon::parse($document['due_date'])
                        ->startOfDay()
                        ->diffInDays(
                            $end->copy()->startOfDay(),
                        );

                if ($overdueDays <= 30) {
                    $buckets['current_0_30'] += $balance;
                } elseif ($overdueDays <= 60) {
                    $buckets['days_31_60'] += $balance;
                } elseif ($overdueDays <= 90) {
                    $buckets['days_61_90'] += $balance;
                } else {
                    $buckets['over_90'] += $balance;
                }
            }

            $rows[] = [
                'month' => $end->format('Y-m'),
                ...$buckets,
                'total_outstanding' => array_sum($buckets),
            ];

            $cursor->addMonth();
        }

        return [
            'columns' => [
                'month',
                'current_0_30',
                'days_31_60',
                'days_61_90',
                'over_90',
                'total_outstanding',
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Reconstruct invoice balances as they actually stood at a historical date.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function historicalOutstandingDocuments(
        string $kind,
        Carbon $asOf,
    ) {
        $organizationId = app(TenantContext::class)->id();

        $documents = DB::table('financial_documents')
            ->where('organization_id', $organizationId)
            ->where('kind', $kind)
            ->whereNotIn('status', ['draft', 'voided', 'superseded'])
            ->whereDate('issue_date', '<=', $asOf)
            ->get([
                'id',
                'party_id',
                'number',
                'issue_date',
                'due_date',
                'total',
                'currency',
            ]);

        if ($documents->isEmpty()) {
            return collect();
        }

        $documentIds = $documents
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $allocations = DB::table('cash_allocations as allocation')
            ->join(
                'cash_movements as movement',
                'movement.id',
                '=',
                'allocation.cash_movement_id',
            )
            ->where('allocation.organization_id', $organizationId)
            ->whereIn('allocation.financial_document_id', $documentIds)
            ->where('movement.status', 'posted')
            ->whereDate('movement.movement_date', '<=', $asOf)
            ->groupBy('allocation.financial_document_id')
            ->selectRaw(
                'allocation.financial_document_id, SUM(allocation.amount) as allocated_total',
            )
            ->pluck(
                'allocated_total',
                'allocation.financial_document_id',
            );

        $creditKind = $kind === 'sale_invoice'
            ? 'sale_credit_note'
            : 'purchase_credit_note';

        $credits = DB::table('financial_documents')
            ->where('organization_id', $organizationId)
            ->where('kind', $creditKind)
            ->whereNotIn('status', ['draft', 'voided', 'superseded'])
            ->whereIn('root_document_id', $documentIds)
            ->whereDate('issue_date', '<=', $asOf)
            ->groupBy('root_document_id')
            ->selectRaw(
                'root_document_id, SUM(total) as credit_total',
            )
            ->pluck(
                'credit_total',
                'root_document_id',
            );

        return $documents
            ->map(function ($document) use ($allocations, $credits): array {
                $allocated = (float) (
                    $allocations[$document->id]
                    ?? 0
                );

                $credit = (float) (
                    $credits[$document->id]
                    ?? 0
                );

                return [
                    ...((array) $document),
                    'historical_balance' => max(
                        0,
                        (float) $document->total
                        - $allocated
                        - $credit,
                    ),
                ];
            })
            ->filter(
                fn (array $document): bool => $document['historical_balance'] > 0.0001,
            )
            ->values();
    }

    public function paymentBehavior(Carbon $from, Carbon $to): array
    {
        $org = app(TenantContext::class)->id();

        $paymentDates = DB::table('cash_allocations as allocation')
            ->join('cash_movements as movement', 'movement.id', '=', 'allocation.cash_movement_id')
            ->where('allocation.organization_id', $org)
            ->where('movement.status', 'posted')
            ->groupBy('allocation.financial_document_id')
            ->selectRaw('allocation.financial_document_id, MAX(movement.movement_date) as last_payment_date, SUM(allocation.amount) as allocated_amount');

        $rows = DB::table('financial_documents as doc')
            ->leftJoin('parties as party', 'party.id', '=', 'doc.party_id')
            ->leftJoinSub($paymentDates, 'payment', function ($join): void {
                $join->on('payment.financial_document_id', '=', 'doc.id');
            })
            ->where('doc.organization_id', $org)
            ->where('doc.kind', 'sale_invoice')
            ->whereNotIn('doc.status', ['draft', 'voided', 'superseded'])
            ->whereBetween('doc.issue_date', [$from, $to])
            ->selectRaw("COALESCE(party.company_name, party.name, 'Unassigned') as customer")
            ->selectRaw('AVG(CASE WHEN doc.paid_total >= doc.total AND doc.due_date IS NOT NULL THEN GREATEST(DATEDIFF(COALESCE(payment.last_payment_date, doc.updated_at), doc.due_date), 0) ELSE NULL END) as avg_delay_days')
            ->selectRaw('MAX(CASE WHEN doc.due_date IS NOT NULL THEN GREATEST(DATEDIFF(COALESCE(payment.last_payment_date, CURRENT_DATE), doc.due_date), 0) ELSE 0 END) as max_delay_days')
            ->selectRaw('SUM(doc.balance_due) as outstanding')
            ->selectRaw('AVG(CASE WHEN doc.paid_total >= doc.total AND (doc.due_date IS NULL OR COALESCE(payment.last_payment_date, DATE(doc.updated_at)) <= doc.due_date) THEN 1 ELSE 0 END) * 100 as on_time_percent')
            ->selectRaw('SUM(doc.paid_total) / NULLIF(SUM(doc.total), 0) * 100 as payment_rate_percent')
            ->selectRaw('AVG(CASE WHEN doc.paid_total >= doc.total THEN 1 ELSE 0 END) * 100 as paid_invoice_percent')
            ->groupByRaw("COALESCE(party.company_name, party.name, 'Unassigned')")
            ->orderByDesc('outstanding')
            ->limit(200)
            ->get();

        return [
            'columns' => [
                'customer',
                'avg_delay_days',
                'on_time_percent',
                'max_delay_days',
                'outstanding',
                'payment_rate_percent',
                'paid_invoice_percent',
            ],
            'rows' => $rows,
        ];
    }

    public function cashConversionCycle(Carbon $from, Carbon $to, ?string $currency): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve($currency);
        $until = $to->copy()->addDay()->toDateString();
        $days = (float) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
        $ledger = app(LedgerReportService::class)->trialBalance($from->toImmutable()->startOfDay(), $to->toImmutable()->startOfDay(), $currency);
        $accounts = collect($ledger['accounts'])->keyBy('code');
        $average = function (string $code, int $sign) use ($accounts, $ledger): ?float {
            $account = $accounts->get($code);
            if (! $ledger['balanced'] || $account === null || $sign * $account['opening'] < 0 || $sign * $account['closing'] < 0) {
                return null;
            }

            return $sign * ($account['opening'] + $account['closing']) / 2;
        };
        $documents = DB::table('financial_documents')->where('organization_id', $org)->where('currency', $currency)
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)->where('issue_date', '>=', $from->toDateString())->where('issue_date', '<', $until);
        $totals = (clone $documents)->whereIn('kind', ['sale_invoice', 'sale_credit_note', 'purchase_invoice', 'purchase_credit_note'])
            ->groupBy('kind')->selectRaw('kind, SUM(total) as total')->pluck('total', 'kind');
        $sales = (float) $totals->get('sale_invoice', 0) - (float) $totals->get('sale_credit_note', 0);
        $purchases = (float) $totals->get('purchase_invoice', 0) - (float) $totals->get('purchase_credit_note', 0);

        $missingCosts = DB::table('financial_document_lines as line')
            ->join('financial_documents as doc', function ($join): void {
                $join->on('doc.id', '=', 'line.financial_document_id')->on('doc.organization_id', '=', 'line.organization_id');
            })
            ->where('doc.organization_id', $org)->where('doc.currency', $currency)->where('doc.kind', 'sale_invoice')
            ->whereIn('doc.status', IncomeStatementService::LIVE_STATUSES)->where('doc.issue_date', '>=', $from->toDateString())->where('doc.issue_date', '<', $until)
            ->where('line.affects_inventory', true)->where(fn ($q) => $q->whereNull('line.cost_price_snapshot')->orWhere('line.cost_price_snapshot', '<=', 0))->count();
        $hasReturns = (clone $documents)->where('kind', 'sale_credit_note')->exists();
        $cost = $accounts->get('5000');
        $cogs = $ledger['balanced'] && $cost !== null && $missingCosts === 0 && ! $hasReturns && $currency === SalesReportCurrency::resolve(null)
            ? (float) $cost['debit'] - (float) $cost['credit'] : null;
        $ar = $average('1100', 1);
        $ap = $average('2000', -1);
        $inventory = $average('1200', 1);
        $dso = $ar !== null && $sales > 0 ? $ar / $sales * $days : null;
        $dpo = $ap !== null && $purchases > 0 ? $ap / $purchases * $days : null;
        $inventoryDays = $inventory !== null && $cogs !== null && $cogs > 0 ? $inventory / $cogs * $days : null;

        return [
            'columns' => ['currency', 'period_days', 'average_receivables', 'average_payables', 'average_ledger_inventory', 'net_invoice_sales', 'net_invoice_purchases', 'recorded_cogs', 'dso', 'dpo', 'inventory_days', 'cash_conversion_cycle'],
            'rows' => [[
                'currency' => $currency, 'period_days' => $days, 'average_receivables' => $ar, 'average_payables' => $ap,
                'average_ledger_inventory' => $inventory, 'net_invoice_sales' => $sales, 'net_invoice_purchases' => $purchases,
                'recorded_cogs' => $cogs, 'dso' => $dso, 'dpo' => $dpo, 'inventory_days' => $inventoryDays,
                'cash_conversion_cycle' => $dso !== null && $dpo !== null && $inventoryDays !== null ? $dso + $inventoryDays - $dpo : null,
            ]],
            'available_currencies' => collect($ledger['currencies'])->merge(app(SalesAnalysisReports::class)->documentCurrencies())->unique()->sort()->values()->all(),
            'meta' => [
                'currency' => $currency, 'missing_cost_lines' => $missingCosts,
                'basis' => 'recorded_ledger_average_and_invoice_totals_proxy_not_audited_cash_cycle',
                'cost_basis' => 'cogs_withheld_for_missing_sales_costs_sales_returns_or_non_base_currency',
            ],
        ];
    }
}
