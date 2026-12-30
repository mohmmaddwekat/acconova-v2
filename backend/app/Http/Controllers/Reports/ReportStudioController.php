<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Finance\LedgerReportService;
use App\Services\Reports\DiscountReportService;
use App\Services\Reports\IncomeStatementService;
use App\Services\Reports\LegacyReportCurrencyGuard;
use App\Services\Reports\PurchaseReportService;
use App\Services\Reports\SalesReportCurrency;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportStudioController extends Controller
{
    private const STUDIO_TOOLS = [
        'interactive-drilldown', 'pivot-builder', 'formula-builder', 'chart-builder', 'dashboard-mode',
        'snapshot-freeze', 'annotations', 'comments', 'approval', 'version-history', 'filter-presets', 'natural-language',
    ];

    private const CURRENCY_FEATURES = [
        'period-comparison', 'purchase-price-variance', 'supplier-performance', 'sales-performance', 'discount-analysis', 'returns-analysis', 'tax-center', 'variance-analysis', 'cash-conversion-cycle', 'stock-valuation',
    ];

    private const STOCK_EVIDENCE_FEATURES = ['inventory-movement', 'inventory-turnover', 'dead-stock'];

    private const PROFIT_FEATURES = [
        'profitability-explorer', 'customer-profitability', 'product-profitability', 'margin-leakage', 'scenario-reports', 'exception-builder', 'top-bottom', 'pareto', 'concentration-risk',
    ];

    public function index(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);
        $org = app(TenantContext::class)->id();
        $user = $request->user();
        $canViewSales = WorkspaceFeaturePermissions::allows($user, 'finance.sales.view');

        return response()->json([
            'features' => $this->catalog(),
            'snapshots' => DB::table('report_snapshots')->where('organization_id', $org)->latest('id')->limit(20)->get()
                ->filter(function ($row) use ($request): bool {
                    $definition = json_decode($row->definition, true) ?: [];
                    $payload = json_decode($row->payload, true) ?: [];
                    $feature = $definition['feature'] ?? null;

                    return is_string($feature) && $feature === ($payload['feature'] ?? null)
                        && $this->canViewFeature($request, $feature)
                        && (! in_array($feature, self::CURRENCY_FEATURES, true) || ($payload['meta']['currency_schema'] ?? null) === 1)
                        && (! in_array($feature, self::PROFIT_FEATURES, true) || ($payload['meta']['profit_schema'] ?? null) === 1)
                        && (! in_array($feature, self::STOCK_EVIDENCE_FEATURES, true) || ($payload['meta']['stock_evidence_schema'] ?? null) === 1);
                })->values(),
            'presets' => DB::table('report_filter_presets')->where('organization_id', $org)->where('user_id', $user->id)->latest('id')->get(),
            'boards' => DB::table('report_boards')->where('organization_id', $org)
                ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('shared', true))
                ->latest('id')->get()->map(function ($row) {
                    $row->layout = json_decode($row->layout ?: '[]', true) ?: [];

                    return $row;
                }),
            'reports' => DB::table('custom_reports')
                ->where('organization_id', $org)
                ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('shared', true))
                ->orderBy('name')
                ->get()
                ->map(fn ($row): array => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'dataset' => $row->dataset,
                    'columns' => json_decode($row->columns ?: '[]', true) ?: [],
                    'filters' => json_decode($row->filters ?: '[]', true) ?: [],
                    'group_by' => $row->group_by,
                    'sort_by' => $row->sort_by,
                    'sort_direction' => $row->sort_direction,
                    'shared' => (bool) $row->shared,
                    'can_edit' => (int) $row->created_by === (int) $user->id,
                    'visualization' => $row->visualization
                        ? (json_decode($row->visualization, true) ?: null)
                        : null,
                    'configuration' => $row->configuration
                        ? (json_decode($row->configuration, true) ?: null)
                        : null,
                ]),
            'annotations' => DB::table('report_annotations as annotation')
                ->leftJoin('users as creator', 'creator.id', '=', 'annotation.created_by')
                ->where('annotation.organization_id', $org)
                ->latest('annotation.id')
                ->limit(30)
                ->get([
                    'annotation.*',
                    'creator.name as creator_name',
                ]),
            'comments' => DB::table('report_comments as comment')
                ->leftJoin('users as creator', 'creator.id', '=', 'comment.created_by')
                ->where('comment.organization_id', $org)
                ->latest('comment.id')
                ->limit(30)
                ->get([
                    'comment.*',
                    'creator.name as creator_name',
                ])
                ->map(function ($row) {
                    $row->mentions = json_decode($row->mentions ?: '[]', true) ?: [];

                    return $row;
                }),
            'approvals' => DB::table('report_approvals as approval')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'approval.reviewed_by')
                ->where('approval.organization_id', $org)
                ->latest('approval.id')
                ->limit(30)
                ->get([
                    'approval.*',
                    'reviewer.name as reviewer_name',
                ]),
            'members' => DB::table('memberships as membership')
                ->join('users as user', 'user.id', '=', 'membership.user_id')
                ->where('membership.organization_id', $org)
                ->orderBy('user.name')
                ->get([
                    'user.id',
                    'user.name',
                ]),
            'targets' => $canViewSales ? DB::table('report_dimension_targets')
                ->where('organization_id', $org)
                ->latest('id')
                ->limit(200)
                ->get() : [],
        ]);
    }

    public function run(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);

        $data = $request->validate([
            'feature' => ['required', 'string', Rule::in($this->runnableFeatures())],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/D'],
            'dimension' => ['nullable', Rule::in(['customer', 'product', 'supplier', 'employee', 'branch', 'warehouse', 'month'])],
            'limit' => ['nullable', 'integer', 'min:3', 'max:100'],
            'metric' => ['nullable', Rule::in(['revenue', 'gross_profit', 'margin_percent', 'quantity', 'discounts', 'outstanding'])],
            'comparison_mode' => ['nullable', Rule::in(['previous_period', 'previous_month', 'previous_quarter', 'ytd_previous_year'])],
            'scenario.sales_percent' => ['nullable', 'numeric', 'between:-90,500'],
            'scenario.cost_percent' => ['nullable', 'numeric', 'between:-90,500'],
            'scenario.currency_percent' => ['nullable', 'numeric', 'between:-90,500'],
            'exception.metric' => ['nullable', Rule::in(['margin', 'overdue_days', 'stock', 'discount'])],
            'exception.operator' => ['nullable', Rule::in(['lt', 'lte', 'gt', 'gte'])],
            'exception.value' => ['nullable', 'numeric'],
        ]);

        $from = Carbon::parse($data['date_from'] ?? now()->startOfYear()->toDateString())->startOfDay();
        $to = Carbon::parse($data['date_to'] ?? now()->toDateString())->endOfDay();
        $feature = $data['feature'];

        abort_unless($this->canViewFeature($request, $feature), 403);

        // Older financial calculations have no complete currency provenance.
        // Until individually converted, never sum known mixed-currency records.
        if (! in_array($feature, [...self::CURRENCY_FEATURES, 'audit-report', 'inventory-movement', 'inventory-turnover', 'dead-stock', 'supplier-delivery-quality', 'production-material-variance', 'staff-payroll-activity'], true)) {
            $currency = app(LegacyReportCurrencyGuard::class)->assertCurrentCurrency(false);
            if (DB::table('financial_documents')->where('organization_id', app(TenantContext::class)->id())
                ->whereIn('kind', ['sale_credit_note', 'purchase_credit_note'])
                ->whereNotIn('status', ['draft', 'voided', 'superseded'])
                ->where(fn ($query) => $query->whereNull('currency')->orWhere('currency', '!=', $currency))->exists()) {
                throw ValidationException::withMessages(['currency' => 'This legacy report cannot combine currencies. / لا يمكن جمع العملات في هذا التقرير القديم.']);
            }
            if (isset($data['currency']) && $data['currency'] !== $currency) {
                throw ValidationException::withMessages(['currency' => 'This legacy report does not support currency selection. / اختيار العملة غير متاح لهذا التقرير القديم.']);
            }
        }

        $result = match ($feature) {
            'period-comparison' => $this->periodComparison($from, $to, $data['comparison_mode'] ?? 'previous_period', $data['currency'] ?? null),
            'variance-analysis' => $this->varianceAnalysis($from, $to, $data['currency'] ?? null),
            'profitability-explorer' => $this->profitability($from, $to, $data['dimension'] ?? 'customer'),
            'margin-leakage' => $this->marginLeakage($from, $to),
            'customer-profitability' => $this->profitability($from, $to, 'customer'),
            'product-profitability' => $this->profitability($from, $to, 'product'),
            'cash-conversion-cycle' => $this->cashConversionCycle($from, $to, $data['currency'] ?? null),
            'receivables-movement' => $this->movementReport($from, $to, 'sale_invoice'),
            'payables-movement' => $this->movementReport($from, $to, 'purchase_invoice'),
            'aging-trend' => $this->agingTrend($from, $to),
            'payment-behavior' => $this->paymentBehavior($from, $to),
            'cashflow-forecast' => $this->cashflowForecast($to),
            'inventory-movement' => $this->inventoryMovement($from, $to),
            'dead-stock' => $this->deadStock($to),
            'inventory-turnover' => $this->inventoryTurnover($from, $to),
            'production-material-variance' => $this->productionMaterialVariance($from, $to),
            'staff-payroll-activity' => $this->staffPayrollActivity($from, $to),
            'stock-valuation' => $this->stockValuation($to, $data['currency'] ?? null),
            'purchase-price-variance' => $this->purchasePriceVariance($from, $to, $data['currency'] ?? null),
            'supplier-performance' => $this->supplierPerformance($from, $to, $data['currency'] ?? null),
            'supplier-delivery-quality' => $this->supplierDeliveryQuality($from, $to),
            'sales-performance' => $this->salesPerformance($from, $to, $data['currency'] ?? null),
            'discount-analysis' => $this->discountAnalysis($from, $to, $data['currency'] ?? null),
            'returns-analysis' => $this->returnsAnalysis($from, $to, $data['currency'] ?? null),
            'tax-center' => $this->taxCenter($from, $to, $data['currency'] ?? null),
            'audit-report' => $this->auditReport($from, $to),
            'exception-builder' => $this->exceptionReport($from, $to, $data['exception'] ?? []),
            'top-bottom' => $this->topBottom(
                $from,
                $to,
                (int) ($data['limit'] ?? 10),
                $data['dimension'] ?? 'customer',
                $data['metric'] ?? 'revenue',
            ),
            'pareto' => $this->pareto(
                $from,
                $to,
                $data['dimension'] ?? 'customer',
                $data['metric'] ?? 'revenue',
            ),
            'concentration-risk' => $this->concentrationRisk(
                $from,
                $to,
                $data['dimension'] ?? 'customer',
                $data['metric'] ?? 'revenue',
            ),
            'scenario-reports' => $this->scenario($from, $to, $data['scenario'] ?? []),
            default => throw ValidationException::withMessages(['feature' => 'This capability is a tool, not a standalone report.']),
        };

        if (in_array($feature, self::CURRENCY_FEATURES, true)) {
            $result['meta']['currency_schema'] = 1;
        } elseif (isset($currency)) {
            $result['meta'] = ['currency' => $currency, ...($result['meta'] ?? [])];
        }

        if (in_array($feature, self::PROFIT_FEATURES, true)) {
            $result['meta']['profit_schema'] = 1;
        }

        if (in_array($feature, self::STOCK_EVIDENCE_FEATURES, true)) {
            $result['meta']['stock_evidence_schema'] = 1;
        }

        return response()->json(['data' => [
            'feature' => $feature,
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            ...$result,
        ]]);
    }

    public function drillDown(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);

        $data = $request->validate([
            'feature' => ['required', 'string', Rule::in($this->runnableFeatures())],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'dimension' => ['nullable', 'string', 'max:160'],
            'dimension_value' => ['nullable', 'string', 'max:255'],
            'metric' => ['nullable', 'string', 'max:100'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/D'],
            'employee_id' => ['nullable', 'integer', 'min:0'],
        ]);

        abort_unless($this->canViewFeature($request, $data['feature']), 403);
        // An unrelated invoice list is not evidence for a stock, audit, forecast,
        // price-variance, or other aggregated result.
        if ($data['feature'] !== 'sales-performance') {
            throw ValidationException::withMessages(['feature' => 'Document drill-down is not available for this report. / تفاصيل المستندات غير متاحة لهذا التقرير.']);
        }

        $org = app(TenantContext::class)->id();
        $from = Carbon::parse($data['date_from'])->startOfDay();
        $to = Carbon::parse($data['date_to'])->endOfDay();

        $documentKind = in_array(
            $data['feature'],
            [
                'supplier-performance',
                'payables-movement',
                'purchase-price-variance',
            ],
            true,
        )
            ? 'purchase_invoice'
            : 'sale_invoice';

        $q = DB::table('financial_documents as doc')
            ->leftJoin('parties as party', function ($join): void {
                $join->on('party.id', '=', 'doc.party_id')->on('party.organization_id', '=', 'doc.organization_id');
            })
            ->where('doc.organization_id', $org)
            ->where('doc.issue_date', '>=', $from->toDateString())
            ->where('doc.issue_date', '<', $to->copy()->addDay()->toDateString())
            ->whereNotIn('doc.status', ['draft', 'voided', 'superseded'])
            ->where('doc.kind', $documentKind);

        $dimension = $data['dimension'] ?? null;
        $value = $data['dimension_value'] ?? null;

        if ($data['feature'] === 'sales-performance') {
            $q->where('doc.currency', SalesReportCurrency::resolve($data['currency'] ?? null))
                ->whereIn('doc.status', IncomeStatementService::LIVE_STATUSES);
            if (isset($data['employee_id'])) {
                if ((int) $data['employee_id'] === 0) {
                    $q->whereNull('doc.created_by');
                } else {
                    $q->where('doc.created_by', $data['employee_id']);
                }
                if ($dimension === 'employee') {
                    $dimension = null;
                }
            }
        }

        if ($value !== null && $value !== '') {
            if (in_array($dimension, ['customer', 'supplier', 'party', 'dimension'], true)) {
                $q->whereRaw("COALESCE(party.company_name, party.name, 'Unassigned') = ?", [$value]);
            } elseif ($dimension === 'branch') {
                $q->whereRaw("COALESCE(doc.branch_label, 'Unassigned') = ?", [$value]);
            } elseif ($dimension === 'month') {
                $q->whereRaw('substr(doc.issue_date, 1, 7) = ?', [$value]);
            } elseif ($dimension === 'employee') {
                $q->leftJoin('users as employee', 'employee.id', '=', 'doc.created_by')
                    ->whereRaw("COALESCE(employee.name, 'Unassigned') = ?", [$value]);
            }
        }

        $months = (clone $q)
            ->selectRaw('substr(doc.issue_date, 1, 7) as label, COUNT(*) as documents, SUM(doc.total) as total, SUM(doc.balance_due) as balance_due')
            ->groupByRaw('substr(doc.issue_date, 1, 7)')
            ->orderBy('label')
            ->get();

        $invoices = (clone $q)
            ->select([
                'doc.id',
                'doc.party_id',
                'doc.number',
                'doc.issue_date',
                'doc.due_date',
                'doc.status',
                'doc.total',
                'doc.paid_total',
                'doc.balance_due',
                'doc.currency',
                DB::raw("COALESCE(party.company_name, party.name, 'Unassigned') as party"),
            ])
            ->latest('doc.issue_date')
            ->limit(100)
            ->get()
            ->map(function ($invoice) use ($documentKind): array {
                $id = (int) $invoice->id;
                $partyId = $invoice->party_id
                    ? (int) $invoice->party_id
                    : null;

                return [
                    'id' => $id,
                    'number' => $invoice->number,
                    'issue_date' => $invoice->issue_date,
                    'due_date' => $invoice->due_date,
                    'status' => $invoice->status,
                    'total' => (float) $invoice->total,
                    'paid_total' => (float) $invoice->paid_total,
                    'balance_due' => (float) $invoice->balance_due,
                    'currency' => $invoice->currency,
                    'party' => $invoice->party,
                    'party_id' => $partyId,
                    'invoice_url' => $documentKind === 'purchase_invoice'
                        ? '/app/invoices/purchases/'.$id
                        : '/app/invoices/sales/'.$id,
                    'party_url' => $partyId
                        ? '/app/parties?party='.$partyId
                        : null,
                ];
            });

        return response()->json(['data' => [
            'breadcrumbs' => [
                ['label' => 'Report', 'value' => $data['feature']],
                ['label' => 'Dimension', 'value' => $value ?: 'All'],
                ['label' => 'Metric', 'value' => $data['metric'] ?? 'value'],
            ],
            'months' => $months,
            'invoices' => $invoices,
        ]]);
    }

    public function saveVisualization(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);

        $data = $request->validate([
            'report_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(['table', 'bar', 'line', 'area', 'pie', 'donut'])],
            'x' => ['nullable', 'string', 'max:100'],
            'y' => ['nullable', 'string', 'max:100'],
        ]);

        $updated = DB::table('custom_reports')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('id', $data['report_id'])
            ->where(function ($query) use ($request): void {
                $query->where('created_by', $request->user()->id)
                    ->orWhere('shared', true);
            })
            ->update([
                'visualization' => json_encode([
                    'type' => $data['type'],
                    'x' => $data['x'] ?? null,
                    'y' => $data['y'] ?? null,
                ], JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

        abort_unless($updated > 0, 404);

        $this->saveReportVersion(
            (int) $data['report_id'],
            (int) $request->user()->id,
        );

        return response()->json(['ok' => true]);
    }

    public function saveConfiguration(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);

        $data = $request->validate([
            'report_id' => ['required', 'integer'],
            'configuration' => ['required', 'array'],
        ]);

        $updated = DB::table('custom_reports')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('id', $data['report_id'])
            ->where('created_by', $request->user()->id)
            ->update([
                'configuration' => json_encode(
                    $data['configuration'],
                    JSON_THROW_ON_ERROR,
                ),
                'updated_at' => now(),
            ]);

        abort_unless($updated > 0, 404);

        $this->saveReportVersion(
            (int) $data['report_id'],
            (int) $request->user()->id,
        );

        return response()->json(['ok' => true]);
    }

    public function naturalLanguage(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);

        $data = $request->validate([
            'query' => ['required', 'string', 'max:500'],
        ]);

        $query = mb_strtolower($data['query']);

        $featureRules = [
            'margin-leakage' => ['margin leakage', 'leakage', 'تسرب', 'هامش منخفض'],
            'customer-profitability' => ['customer profit', 'customer profitability', 'ربحية العميل', 'ربحية العملاء'],
            'product-profitability' => ['product profit', 'product profitability', 'ربحية المنتج', 'ربحية المنتجات'],
            'profitability-explorer' => ['profit', 'profitability', 'ربح', 'ربحية'],
            'cash-conversion-cycle' => ['cash conversion', 'dso', 'dpo', 'دورة تحويل النقد'],
            'receivables-movement' => ['receivable movement', 'حركة الذمم المدينة'],
            'payables-movement' => ['payable movement', 'حركة الذمم الدائنة'],
            'aging-trend' => ['aging trend', 'اتجاه الذمم', 'اعمار الذمم', 'أعمار الذمم'],
            'payment-behavior' => ['payment behavior', 'سلوك الدفع', 'تأخير العملاء'],
            'cashflow-forecast' => ['cashflow forecast', 'cash flow forecast', 'توقع التدفق', 'تدفق نقدي', 'سيولة'],
            'dead-stock' => ['dead stock', 'slow moving', 'راكد', 'بطيء الحركة'],
            'inventory-turnover' => ['inventory turnover', 'دوران المخزون'],
            'stock-valuation' => ['stock valuation', 'inventory valuation', 'تقييم المخزون', 'قيمة المخزون'],
            'inventory-movement' => ['inventory movement', 'stock movement', 'حركة المخزون', 'مخزون'],
            'purchase-price-variance' => ['purchase price', 'price variance', 'سعر الشراء', 'انحراف الشراء'],
            'supplier-performance' => ['supplier performance', 'أداء المورد', 'اداء المورد'],
            'sales-performance' => ['sales performance', 'salesperson', 'أداء المبيعات', 'مندوب'],
            'discount-analysis' => ['discount analysis', 'discount', 'خصم', 'خصومات'],
            'returns-analysis' => ['returns', 'credit notes', 'مرتجعات', 'إشعارات دائنة', 'اشعارات دائنة'],
            'tax-center' => ['tax', 'vat', 'ضريبة', 'ضرائب'],
            'audit-report' => ['audit', 'changes', 'تدقيق', 'تغييرات'],
            'variance-analysis' => ['actual vs budget', 'actual vs target', 'variance', 'انحراف', 'ميزانية مقابل'],
            'top-bottom' => ['top 10', 'bottom 10', 'top ', 'bottom ', 'أعلى', 'ادنى', 'أدنى'],
            'pareto' => ['pareto', '80/20', '80 20', 'باريتو'],
            'concentration-risk' => ['concentration', 'dependency risk', 'تركز', 'تركيز الإيراد', 'اعتماد على عميل'],
            'scenario-reports' => ['scenario', 'what if', 'سيناريو', 'ماذا لو'],
            'period-comparison' => ['compare period', 'comparison', 'مقارنة', 'مقابل الشهر', 'مقابل السنة'],
        ];

        $feature = 'customer-profitability';

        foreach ($featureRules as $candidate => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($query, $needle)) {
                    $feature = $candidate;
                    break 2;
                }
            }
        }

        $dimensionRules = [
            'product' => ['product', 'products', 'منتج', 'منتجات'],
            'supplier' => ['supplier', 'suppliers', 'مورد', 'موردين'],
            'employee' => ['employee', 'salesperson', 'staff', 'موظف', 'مندوب'],
            'branch' => ['branch', 'branches', 'فرع', 'فروع'],
            'warehouse' => ['warehouse', 'warehouses', 'مستودع', 'مستودعات'],
            'month' => ['by month', 'monthly', 'حسب الشهر', 'شهري'],
            'customer' => ['customer', 'customers', 'client', 'عميل', 'عملاء'],
        ];

        $dimension = 'customer';

        foreach ($dimensionRules as $candidate => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($query, $needle)) {
                    $dimension = $candidate;
                    break 2;
                }
            }
        }

        $metricRules = [
            'gross_profit' => ['gross profit', 'profit', 'ربح إجمالي', 'الربح'],
            'margin_percent' => ['margin', 'هامش'],
            'quantity' => ['quantity', 'units', 'كمية', 'كميات'],
            'discounts' => ['discount', 'خصم'],
            'outstanding' => ['outstanding', 'balance due', 'مستحق', 'متبقي'],
            'revenue' => ['revenue', 'sales', 'إيراد', 'ايراد', 'مبيعات'],
        ];

        $metric = 'revenue';

        foreach ($metricRules as $candidate => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($query, $needle)) {
                    $metric = $candidate;
                    break 2;
                }
            }
        }

        $to = now();
        $from = now()->subMonths(6)->startOfDay();
        $comparisonMode = 'previous_period';

        if (
            str_contains($query, 'this month')
            || str_contains($query, 'هذا الشهر')
            || str_contains($query, 'الشهر الحالي')
        ) {
            $from = now()->startOfMonth();
        } elseif (
            str_contains($query, 'this quarter')
            || str_contains($query, 'هذا الربع')
            || str_contains($query, 'الربع الحالي')
        ) {
            $from = now()->startOfQuarter();
        } elseif (
            str_contains($query, 'ytd')
            || str_contains($query, 'year to date')
            || str_contains($query, 'من بداية السنة')
        ) {
            $from = now()->startOfYear();
            $comparisonMode = 'ytd_previous_year';
        } elseif (
            preg_match('/(\d+)\s*(day|days|يوم|أيام|ايام)/u', $query, $match)
        ) {
            $from = now()->subDays(max(1, min(730, (int) $match[1])))->startOfDay();
        } elseif (
            preg_match('/(\d+)\s*(month|months|شهر|شهور|أشهر|اشهر)/u', $query, $match)
        ) {
            $from = now()->subMonths(max(1, min(36, (int) $match[1])))->startOfDay();
        } elseif (
            preg_match('/(\d+)\s*(year|years|سنة|سنوات)/u', $query, $match)
        ) {
            $from = now()->subYears(max(1, min(5, (int) $match[1])))->startOfDay();
        }

        if (
            str_contains($query, 'previous month')
            || str_contains($query, 'الشهر السابق')
        ) {
            $comparisonMode = 'previous_month';
        }

        if (
            str_contains($query, 'previous quarter')
            || str_contains($query, 'الربع السابق')
        ) {
            $comparisonMode = 'previous_quarter';
        }

        return response()->json([
            'data' => [
                'feature' => $feature,
                'dimension' => $dimension,
                'metric' => $metric,
                'comparison_mode' => $comparisonMode,
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
                'explanation' => 'Review these settings before running the report.',
            ],
        ]);
    }

    public function snapshot(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);
        $data = $request->validate([
            'report_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:180'],
            'as_of_date' => ['required', 'date'],
            'definition' => ['required', 'array'],
            'payload' => ['required', 'array'],
        ]);

        $feature = $data['definition']['feature'] ?? null;
        abort_unless(is_string($feature) && $feature === ($data['payload']['feature'] ?? null)
            && $this->canViewFeature($request, $feature), 403);
        if (in_array($feature, self::CURRENCY_FEATURES, true) && ($data['payload']['meta']['currency_schema'] ?? null) !== 1) {
            throw ValidationException::withMessages(['payload' => 'Run the currency-aware report again before saving. / أعد تشغيل التقرير بالعملة قبل الحفظ.']);
        }

        if (in_array($feature, self::PROFIT_FEATURES, true) && ($data['payload']['meta']['profit_schema'] ?? null) !== 1) {
            throw ValidationException::withMessages(['payload' => 'Run the report again before saving. / أعد تشغيل التقرير قبل الحفظ.']);
        }

        if (in_array($feature, self::STOCK_EVIDENCE_FEATURES, true) && ($data['payload']['meta']['stock_evidence_schema'] ?? null) !== 1) {
            throw ValidationException::withMessages(['payload' => 'Run the stock report again before saving. / أعد تشغيل تقرير المخزون قبل الحفظ.']);
        }

        $id = DB::table('report_snapshots')->insertGetId([
            'organization_id' => app(TenantContext::class)->id(),
            'report_id' => $data['report_id'] ?? null,
            'created_by' => $request->user()->id,
            'name' => $data['name'],
            'as_of_date' => $data['as_of_date'],
            'definition' => json_encode($data['definition'], JSON_THROW_ON_ERROR),
            'payload' => json_encode($data['payload'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function annotation(Request $request): JsonResponse
    {
        return $this->storeTextItem($request, 'report_annotations', true);
    }

    public function comment(Request $request): JsonResponse
    {
        return $this->storeTextItem($request, 'report_comments', false);
    }

    private function storeTextItem(
        Request $request,
        string $table,
        bool $annotation,
    ): JsonResponse {
        abort_unless($this->canViewReports($request), 403);

        $data = $request->validate([
            'report_id' => ['nullable', 'integer'],
            'anchor_key' => ['nullable', 'string', 'max:180'],
            'period_date' => ['nullable', 'date'],
            'body' => ['required', 'string', 'max:4000'],
            'mentions' => ['nullable', 'array', 'max:20'],
            'mentions.*' => ['integer'],
        ]);

        $organizationId = app(TenantContext::class)->id();

        $row = [
            'organization_id' => $organizationId,
            'report_id' => $data['report_id'] ?? null,
            'created_by' => $request->user()->id,
            'anchor_key' => $data['anchor_key'] ?? null,
            'body' => $data['body'],
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($annotation) {
            $row['period_date'] = $data['period_date'] ?? null;
        } else {
            $mentions = collect($data['mentions'] ?? [])
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values();

            $validMentions = DB::table('memberships')
                ->where('organization_id', $organizationId)
                ->whereIn('user_id', $mentions->all())
                ->pluck('user_id')
                ->map(fn ($id): int => (int) $id)
                ->values();

            $row['mentions'] = json_encode(
                $validMentions->all(),
                JSON_THROW_ON_ERROR,
            );
        }

        $id = DB::table($table)->insertGetId($row);

        if (! $annotation) {
            $reportName = null;

            if (! empty($data['report_id'])) {
                $reportName = DB::table('custom_reports')
                    ->where('organization_id', $organizationId)
                    ->where('id', (int) $data['report_id'])
                    ->value('name');
            }

            $senderName = (string) ($request->user()->name ?? 'Team member');

            foreach ($validMentions ?? collect() as $mentionedUserId) {
                if ((int) $mentionedUserId === (int) $request->user()->id) {
                    continue;
                }

                DB::table('workspace_notifications')->insertOrIgnore([
                    'organization_id' => $organizationId,
                    'user_id' => (int) $mentionedUserId,
                    'event_key' => 'report-comment:'.$id.':'.$mentionedUserId,
                    'kind' => 'report_mention',
                    'category' => 'activity',
                    'data' => json_encode([
                        'name' => $senderName,
                        'detail' => $reportName
                            ?: ($data['anchor_key'] ?? 'Report'),
                    ], JSON_THROW_ON_ERROR),
                    'url' => '/app/reports/studio',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return response()->json(['id' => $id], 201);
    }

    public function approval(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);
        $data = $request->validate([
            'report_id' => ['required', 'integer'],
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::table('report_approvals')->updateOrInsert(
            [
                'organization_id' => app(TenantContext::class)->id(),
                'report_id' => $data['report_id'],
            ],
            [
                'reviewed_by' => $request->user()->id,
                'status' => $data['status'],
                'note' => $data['note'] ?? null,
                'reviewed_at' => $data['status'] === 'pending' ? null : now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function saveTarget(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request) && WorkspaceFeaturePermissions::allows($request->user(), 'finance.sales.view'), 403);

        $data = $request->validate([
            'dimension_type' => ['required', Rule::in(['employee'])],
            'dimension_id' => ['required', 'integer'],
            'metric' => ['required', Rule::in(['sales'])],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'target_value' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        $organizationId = app(TenantContext::class)->id();

        $isMember = DB::table('memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $data['dimension_id'])
            ->exists();

        abort_unless($isMember, 422);

        DB::table('report_dimension_targets')->updateOrInsert(
            [
                'organization_id' => $organizationId,
                'dimension_type' => $data['dimension_type'],
                'dimension_id' => $data['dimension_id'],
                'metric' => $data['metric'],
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
            ],
            [
                'target_value' => $data['target_value'],
                'currency' => isset($data['currency'])
                    ? strtoupper($data['currency'])
                    : null,
                'created_by' => $request->user()->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function preset(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scope' => ['nullable', 'string', 'max:80'],
            'filters' => ['required', 'array'],
        ]);

        $id = DB::table('report_filter_presets')->insertGetId([
            'organization_id' => app(TenantContext::class)->id(),
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'scope' => $data['scope'] ?? 'reports',
            'filters' => json_encode($data['filters'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function board(Request $request): JsonResponse
    {
        abort_unless($this->canViewReports($request), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'layout' => ['required', 'array', 'min:4', 'max:8'],
            'shared' => ['nullable', 'boolean'],
        ]);

        $id = DB::table('report_boards')->insertGetId([
            'organization_id' => app(TenantContext::class)->id(),
            'created_by' => $request->user()->id,
            'name' => $data['name'],
            'layout' => json_encode($data['layout'], JSON_THROW_ON_ERROR),
            'shared' => (bool) ($data['shared'] ?? false),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    private function periodComparison(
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

        $current = $this->salesTotal($currentFrom, $currentTo, $currency);
        $previous = $this->salesTotal($previousFrom, $previousTo, $currency);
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

    private function varianceAnalysis(Carbon $from, Carbon $to, ?string $currency): array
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

    private function profitability(Carbon $from, Carbon $to, string $dimension): array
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

    private function marginLeakage(Carbon $from, Carbon $to): array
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

    private function movementReport(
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

    private function agingTrend(Carbon $from, Carbon $to): array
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
    private function historicalOutstandingDocuments(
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

    private function paymentBehavior(Carbon $from, Carbon $to): array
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

    private function cashflowForecast(Carbon $asOf): array
    {
        $org = app(TenantContext::class)->id();
        $rows = [];

        foreach ([7, 30, 60, 90] as $days) {
            $end = $asOf->copy()->addDays($days);

            $receivables = (float) DB::table('financial_documents')
                ->where('organization_id', $org)
                ->where('kind', 'sale_invoice')
                ->whereNotIn('status', ['draft', 'voided', 'superseded'])
                ->where('balance_due', '>', 0)
                ->whereBetween('due_date', [$asOf, $end])
                ->sum('balance_due');

            $payables = (float) DB::table('financial_documents')
                ->where('organization_id', $org)
                ->where('kind', 'purchase_invoice')
                ->whereNotIn('status', ['draft', 'voided', 'superseded'])
                ->where('balance_due', '>', 0)
                ->whereBetween('due_date', [$asOf, $end])
                ->sum('balance_due');

            $recurringExpenses = $this->forecastRecurringExpenses(
                $org,
                $asOf,
                $end,
            );

            $paymentPlansIn = $this->forecastPaymentPlans(
                $org,
                $asOf,
                $end,
                'incoming',
            );

            $paymentPlansOut = $this->forecastPaymentPlans(
                $org,
                $asOf,
                $end,
                'outgoing',
            );

            $expectedIn = $receivables + $paymentPlansIn;
            $expectedOut = $payables + $recurringExpenses + $paymentPlansOut;

            $rows[] = [
                'horizon_days' => $days,
                'receivables_in' => $receivables,
                'payment_plans_in' => $paymentPlansIn,
                'expected_in' => $expectedIn,
                'payables_out' => $payables,
                'recurring_expenses_out' => $recurringExpenses,
                'payment_plans_out' => $paymentPlansOut,
                'expected_out' => $expectedOut,
                'net_cashflow' => $expectedIn - $expectedOut,
            ];
        }

        return [
            'columns' => [
                'horizon_days',
                'receivables_in',
                'payment_plans_in',
                'expected_in',
                'payables_out',
                'recurring_expenses_out',
                'payment_plans_out',
                'expected_out',
                'net_cashflow',
            ],
            'rows' => $rows,
        ];
    }

    private function forecastRecurringExpenses(
        int $organizationId,
        Carbon $from,
        Carbon $to,
    ): float {
        $total = 0.0;

        $expenses = DB::table('recurring_expenses')
            ->where('organization_id', $organizationId)
            ->where('active', true)
            ->whereDate('next_due_on', '<=', $to)
            ->get([
                'amount',
                'frequency',
                'next_due_on',
            ]);

        foreach ($expenses as $expense) {
            $due = Carbon::parse($expense->next_due_on)->startOfDay();
            $iterations = 0;

            while ($due < $from && $iterations < 500) {
                $due = $this->advanceRecurringDate(
                    $due,
                    (string) $expense->frequency,
                    1,
                );
                $iterations++;
            }

            while ($due <= $to && $iterations < 500) {
                $total += (float) $expense->amount;
                $due = $this->advanceRecurringDate(
                    $due,
                    (string) $expense->frequency,
                    1,
                );
                $iterations++;
            }
        }

        return $total;
    }

    private function forecastPaymentPlans(
        int $organizationId,
        Carbon $from,
        Carbon $to,
        string $direction,
    ): float {
        $total = 0.0;

        $plans = DB::table('payment_plans')
            ->where('organization_id', $organizationId)
            ->where('active', true)
            ->where('direction', $direction)
            ->whereDate('next_due_on', '<=', $to)
            ->get([
                'amount',
                'frequency',
                'interval_count',
                'next_due_on',
            ]);

        foreach ($plans as $plan) {
            $due = Carbon::parse($plan->next_due_on)->startOfDay();
            $frequency = (string) $plan->frequency;
            $interval = max(1, (int) ($plan->interval_count ?? 1));
            $iterations = 0;

            while ($due < $from && $iterations < 500) {
                if ($frequency === 'once') {
                    break;
                }

                $due = $this->advanceRecurringDate(
                    $due,
                    $frequency,
                    $interval,
                );
                $iterations++;
            }

            if ($frequency === 'once') {
                if ($due >= $from && $due <= $to) {
                    $total += (float) $plan->amount;
                }

                continue;
            }

            while ($due <= $to && $iterations < 500) {
                if ($due >= $from) {
                    $total += (float) $plan->amount;
                }

                $due = $this->advanceRecurringDate(
                    $due,
                    $frequency,
                    $interval,
                );
                $iterations++;
            }
        }

        return $total;
    }

    private function advanceRecurringDate(
        Carbon $date,
        string $frequency,
        int $interval = 1,
    ): Carbon {
        return match ($frequency) {
            'daily' => $date->copy()->addDays($interval),
            'weekly' => $date->copy()->addWeeks($interval),
            'quarterly' => $date->copy()->addMonths(3 * $interval),
            'yearly' => $date->copy()->addYears($interval),
            default => $date->copy()->addMonths($interval),
        };
    }

    private function inventoryMovement(Carbon $from, Carbon $to): array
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

    private function deadStock(Carbon $asOf): array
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

    private function inventoryTurnover(Carbon $from, Carbon $to): array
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

    private function productionMaterialVariance(Carbon $from, Carbon $to): array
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

    private function staffPayrollActivity(Carbon $from, Carbon $to): array
    {
        $org = app(TenantContext::class)->id();
        $entries = DB::table('staff_entries as entry')
            ->join('staff_members as staff', function ($join): void {
                $join->on('staff.id', '=', 'entry.staff_member_id')->on('staff.organization_id', '=', 'entry.organization_id');
            })
            ->leftJoin('departments as department', function ($join): void {
                $join->on('department.id', '=', 'staff.department_id')->on('department.organization_id', '=', 'staff.organization_id');
            })
            ->where('entry.organization_id', $org)->whereNull('entry.deleted_at')->where('entry.kind', '!=', 'terms')
            ->where('entry.occurred_on', '>=', $from->toDateString())
            ->where('entry.occurred_on', '<', $to->copy()->addDay()->toDateString())
            ->get(['entry.staff_member_id', 'entry.terms', 'entry.kind', 'entry.amount', 'staff.name', 'department.name as department']);
        $knownKinds = ['work', 'bonus', 'allowance', 'monthly_allowance', 'overtime', 'deduction', 'advance', 'payment'];
        $classified = $entries->map(function (object $entry): object {
            $terms = json_decode((string) $entry->terms, true);
            $currency = is_array($terms) ? ($terms['currency'] ?? null) : null;
            $entry->recorded_currency = is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? $currency : 'unknown';

            return $entry;
        });
        $rows = $classified->groupBy(fn ($entry): string => $entry->staff_member_id.':'.$entry->recorded_currency)
            ->map(function (Collection $group) use ($knownKinds): array {
                $first = $group->first();
                $knownCurrency = $first->recorded_currency !== 'unknown';
                $sums = $group->whereIn('kind', $knownKinds)->groupBy('kind')->map(fn (Collection $items): float => (float) $items->sum('amount'));
                $gross = (float) $sums->get('work', 0) + (float) $sums->get('bonus', 0)
                    + (float) $sums->get('allowance', 0) + (float) $sums->get('monthly_allowance', 0) + (float) $sums->get('overtime', 0);

                return [
                    'employee' => $first->name,
                    'current_department' => $first->department,
                    'currency' => $first->recorded_currency,
                    'entries_count' => $group->count(),
                    'booked_work' => $knownCurrency ? (float) $sums->get('work', 0) : null,
                    'booked_bonus' => $knownCurrency ? (float) $sums->get('bonus', 0) : null,
                    'booked_allowance' => $knownCurrency ? (float) $sums->get('allowance', 0) + (float) $sums->get('monthly_allowance', 0) : null,
                    'booked_overtime' => $knownCurrency ? (float) $sums->get('overtime', 0) : null,
                    'booked_gross' => $knownCurrency ? $gross : null,
                    'booked_deductions' => $knownCurrency ? -(float) $sums->get('deduction', 0) : null,
                    'booked_advances' => $knownCurrency ? -(float) $sums->get('advance', 0) : null,
                    'booked_payments' => $knownCurrency ? -(float) $sums->get('payment', 0) : null,
                    'period_ledger_change' => $knownCurrency && $group->whereNotIn('kind', $knownKinds)->isEmpty() ? (float) $sums->sum() : null,
                    'unclassified_entries' => $group->whereNotIn('kind', $knownKinds)->count(),
                ];
            })->sortBy('employee')->values();

        return [
            'columns' => ['employee', 'current_department', 'currency', 'entries_count', 'booked_work', 'booked_bonus', 'booked_allowance', 'booked_overtime', 'booked_gross', 'booked_deductions', 'booked_advances', 'booked_payments', 'period_ledger_change', 'unclassified_entries'],
            'rows' => $rows,
            'meta' => [
                'unknown_currency_entries' => $classified->where('recorded_currency', 'unknown')->count(),
                'basis' => 'recorded_staff_ledger_activity_not_recalculated_salary_or_outstanding_balance',
            ],
        ];
    }

    private function stockValuation(?Carbon $asOf = null, ?string $currency = null): array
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
            'available_currencies' => $this->documentCurrencies(),
            'meta' => [
                'currency' => $currency,
                'missing_price_rows' => $rows->filter(fn (array $row): bool => $row['estimated_stock_value'] === null)->count(),
                'valuation_method' => 'last_recorded_purchase_unit_price_net_discount_before_tax_not_carrying_value',
            ],
        ];
    }

    private function purchasePriceVariance(Carbon $from, Carbon $to, ?string $currency = null): array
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

    private function supplierPerformance(Carbon $from, Carbon $to, ?string $currency = null): array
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

    private function supplierDeliveryQuality(Carbon $from, Carbon $to): array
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

    private function salesPerformance(Carbon $from, Carbon $to, ?string $currency): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve($currency);
        $until = $to->copy()->addDay()->toDateString();
        // Aggregate line evidence per document first. SUM(DISTINCT amount) incorrectly
        // drops separate invoices with equal values; joining raw lines multiplies them.
        $lineTotals = DB::table('financial_document_lines as line')
            ->join('financial_documents as invoice', function ($join): void {
                $join->on('invoice.id', '=', 'line.financial_document_id')->on('invoice.organization_id', '=', 'line.organization_id');
            })
            ->where('line.organization_id', $org)
            ->where('invoice.kind', 'sale_invoice')
            ->where('invoice.currency', $currency)
            ->whereIn('invoice.status', IncomeStatementService::LIVE_STATUSES)
            ->where('invoice.issue_date', '>=', $from->toDateString())
            ->where('invoice.issue_date', '<', $until)
            ->selectRaw('line.financial_document_id, count(*) as line_count')
            ->selectRaw('sum(case when line.quantity <> 0 and coalesce(line.cost_price_snapshot, 0) <= 0 then 1 else 0 end) as missing_costs')
            ->selectRaw('sum(line.line_subtotal - line.line_discount - (coalesce(line.cost_price_snapshot, 0) * line.quantity)) as snapshot_margin')
            ->groupBy('line.financial_document_id');

        $rows = DB::table('financial_documents as doc')
            ->leftJoin('users as user', 'user.id', '=', 'doc.created_by')
            ->leftJoinSub($lineTotals, 'line_totals', 'line_totals.financial_document_id', '=', 'doc.id')
            ->where('doc.organization_id', $org)
            ->where('doc.kind', 'sale_invoice')
            ->where('doc.currency', $currency)
            ->whereIn('doc.status', IncomeStatementService::LIVE_STATUSES)
            ->where('doc.issue_date', '>=', $from->toDateString())
            ->where('doc.issue_date', '<', $until)
            ->selectRaw('doc.created_by as employee_id')
            ->selectRaw("COALESCE(user.name, 'Unassigned') as employee")
            ->selectRaw('count(*) as deals, sum(doc.total) as sales, sum(doc.discount_total) as discounts, sum(doc.paid_total) as collections, avg(doc.total) as average_deal')
            ->selectRaw('sum(coalesce(line_totals.snapshot_margin, 0)) as gross_profit')
            ->selectRaw('sum(case when coalesce(line_totals.line_count, 0) = 0 or coalesce(line_totals.missing_costs, 0) > 0 then 1 else 0 end) as invoices_missing_cost')
            ->groupBy('doc.created_by', 'user.name')
            ->orderByDesc('sales')
            ->get()
            ->map(function ($row) use ($org, $from, $to, $until, $currency): array {
                $returns = (float) DB::table('financial_documents')
                    ->where('organization_id', $org)
                    ->where('kind', 'sale_credit_note')
                    ->where('currency', $currency)
                    ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
                    ->where('created_by', $row->employee_id)
                    ->where('issue_date', '>=', $from->toDateString())
                    ->where('issue_date', '<', $until)
                    ->sum('total');

                // Only an explicitly currency-denominated employee target for
                // this exact period can be compared to sales; not a workspace
                // target assigned to every employee, or a partial-period goal.
                $target = $row->employee_id ? DB::table('report_dimension_targets')
                    ->where('organization_id', $org)
                    ->where('dimension_type', 'employee')
                    ->where('dimension_id', $row->employee_id)
                    ->where('metric', 'sales')
                    ->where('currency', $currency)
                    ->whereDate('period_start', $from->toDateString())
                    ->whereDate('period_end', $to->toDateString())
                    ->value('target_value') : null;
                $target = $target === null ? null : (float) $target;
                $sales = (float) $row->sales;

                return [
                    'employee_id' => (int) ($row->employee_id ?? 0),
                    'employee' => $row->employee,
                    'currency' => $currency,
                    'sales' => $sales,
                    'gross_profit' => $currency === SalesReportCurrency::resolve(null) && (int) $row->invoices_missing_cost === 0 ? (float) $row->gross_profit : null,
                    'invoices_missing_cost' => (int) $row->invoices_missing_cost,
                    'average_deal' => (float) $row->average_deal,
                    'collections' => (float) $row->collections,
                    'discounts' => (float) $row->discounts,
                    'returns' => $returns,
                    'deals' => (int) $row->deals,
                    'target' => $target,
                    'target_achievement_percent' => $target !== null && $target > 0 ? ($sales / $target) * 100 : null,
                ];
            });

        return [
            'columns' => [
                'employee',
                'currency',
                'sales',
                'gross_profit',
                'invoices_missing_cost',
                'average_deal',
                'collections',
                'discounts',
                'returns',
                'deals',
                'target',
                'target_achievement_percent',
            ],
            'rows' => $rows,
            'available_currencies' => SalesReportCurrency::available(),
            'meta' => [
                'currency' => $currency,
                'target_scope' => 'employee_exact_period_and_currency',
                'sales_basis' => 'live_invoice_total_including_tax_before_returns',
                'collections_basis' => 'recorded_invoice_paid_total_not_cash',
                'profit_basis' => 'invoice_line_snapshot_margin_base_currency_before_returns_and_expenses',
            ],
        ];
    }

    private function discountAnalysis(Carbon $from, Carbon $to, ?string $currency = null): array
    {
        $report = app(DiscountReportService::class)->forRange($from->toImmutable()->startOfDay(), $to->toImmutable()->startOfDay(), $currency);

        // Invoice line reductions and standalone after-sale adjustments are
        // deliberately separate. No causal claim about volumes or profit.
        return [
            'columns' => ['currency', 'gross_before_discount', 'discounts', 'after_sale_adjustments', 'invoice_discount_percent'],
            'rows' => [[
                'currency' => $report['currency'],
                'gross_before_discount' => $report['totals']['gross'],
                'discounts' => $report['totals']['on_invoices'],
                'after_sale_adjustments' => $report['totals']['after_sale'],
                'invoice_discount_percent' => $report['totals']['gross'] > 0 ? $report['totals']['on_invoices'] / $report['totals']['gross'] * 100 : null,
            ]],
            'available_currencies' => $report['available_currencies'],
            'meta' => ['currency' => $report['currency']],
        ];
    }

    private function documentCurrencies(): array
    {
        return DB::table('financial_documents')
            ->where('organization_id', app(TenantContext::class)->id())
            ->whereIn('kind', ['sale_invoice', 'purchase_invoice', 'sale_credit_note', 'purchase_credit_note'])
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->distinct()->pluck('currency')->push(SalesReportCurrency::resolve(null))
            ->filter(fn ($code): bool => is_string($code) && preg_match('/^[A-Z]{3}$/D', $code) === 1)
            ->unique()->sort()->values()->all();
    }

    private function returnsAnalysis(Carbon $from, Carbon $to, ?string $currency): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve($currency);
        $until = $to->copy()->addDay()->toDateString();

        $credits = DB::table('financial_documents as doc')
            ->leftJoin('parties as party', function ($join): void {
                $join->on('party.id', '=', 'doc.party_id')->on('party.organization_id', '=', 'doc.organization_id');
            })
            ->where('doc.organization_id', $org)
            ->where('doc.currency', $currency)
            ->whereIn('doc.kind', ['sale_credit_note', 'purchase_credit_note'])
            ->where('doc.issue_date', '>=', $from->toDateString())
            ->where('doc.issue_date', '<', $until)
            ->whereIn('doc.status', IncomeStatementService::LIVE_STATUSES)
            ->selectRaw('doc.kind')
            ->selectRaw("COALESCE(party.company_name, party.name, 'Unassigned') as party")
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(doc.total) as amount')
            ->groupBy('doc.kind', 'doc.party_id', 'party.company_name', 'party.name')
            ->get()
            ->map(fn ($row): array => [
                'kind' => $row->kind,
                'party' => $row->party,
                'reason' => null,
                'status' => 'posted',
                'count' => (int) $row->count,
                'amount' => (float) $row->amount,
            ]);

        $postedReturns = DB::table('party_adjustments as credit')
            ->join('parties as party', 'party.id', '=', 'credit.party_id')
            ->where('credit.organization_id', $org)->where('credit.status', 'posted')
            ->whereNotNull('credit.return_request_id')->where('credit.currency', $currency)
            ->where('credit.adjustment_date', '>=', $from->toDateString())->where('credit.adjustment_date', '<', $to->copy()->addDay()->toDateString())
            ->get(['credit.side', 'credit.amount', 'credit.reason', 'party.name', 'party.company_name'])
            ->map(fn ($row): array => [
                'kind' => $row->side === 'customer' ? 'sale_credit_note' : 'purchase_credit_note',
                'party' => $row->company_name ?: $row->name, 'reason' => $row->reason,
                'status' => 'posted', 'count' => 1, 'amount' => (float) $row->amount,
            ]);
        $credits = $credits->concat($postedReturns);

        // A request's original invoice total is not a refund amount. Request
        // quantities can combine incompatible products and units, too.
        $requests = DB::table('return_requests as request')
            ->leftJoin('parties as party', function ($join): void {
                $join->on('party.id', '=', 'request.party_id')->on('party.organization_id', '=', 'request.organization_id');
            })
            ->join('financial_documents as source', function ($join): void {
                $join->on('source.id', '=', 'request.financial_document_id')->on('source.organization_id', '=', 'request.organization_id');
            })
            ->where('request.organization_id', $org)
            ->where('source.currency', $currency)
            ->whereNull('request.posted_on')
            ->where('request.created_at', '>=', $from->toDateString())
            ->where('request.created_at', '<', $until)
            ->selectRaw('request.kind, request.status, request.reason')
            ->selectRaw("COALESCE(party.company_name, party.name, 'Unassigned') as party")
            ->selectRaw('COUNT(*) as count')
            ->groupBy('request.kind', 'request.status', 'request.reason', 'request.party_id', 'party.company_name', 'party.name')
            ->get()
            ->map(fn ($row): array => [
                'kind' => $row->kind.'_request',
                'party' => $row->party,
                'reason' => $row->reason,
                'status' => $row->status,
                'count' => (int) $row->count,
                'amount' => null,
            ]);

        $sales = (float) DB::table('financial_documents')
            ->where('organization_id', $org)->where('kind', 'sale_invoice')->where('currency', $currency)
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->where('issue_date', '>=', $from->toDateString())->where('issue_date', '<', $until)
            ->sum('total');
        $creditsAmount = (float) $credits->where('kind', 'sale_credit_note')->sum('amount');

        return [
            'columns' => ['kind', 'party', 'reason', 'status', 'count', 'amount', 'currency'],
            'rows' => $credits->sortByDesc('amount')->concat($requests)
                ->map(fn (array $row): array => [...$row, 'currency' => $currency])->values(),
            'available_currencies' => $this->documentCurrencies(),
            'meta' => [
                'currency' => $currency,
                'sales_invoice_total' => $sales,
                'sales_credit_note_total' => $creditsAmount,
                'sales_credit_to_invoice_percent' => $sales > 0 ? $creditsAmount / $sales * 100 : null,
                'basis' => 'posted_credit_note_totals_including_tax_not_cash_refunds',
                'request_basis' => 'counts_by_status_not_additive_to_credit_notes',
            ],
        ];
    }

    private function taxCenter(Carbon $from, Carbon $to, ?string $currency): array
    {
        $org = app(TenantContext::class)->id();
        $currency = SalesReportCurrency::resolve($currency);

        $rows = DB::table('financial_documents')
            ->where('organization_id', $org)
            ->where('currency', $currency)
            ->where('issue_date', '>=', $from->toDateString())
            ->where('issue_date', '<', $to->copy()->addDay()->toDateString())
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->whereIn('kind', ['sale_invoice', 'purchase_invoice', 'sale_credit_note', 'purchase_credit_note'])
            ->selectRaw('substr(issue_date, 1, 7) as period')
            ->selectRaw("SUM(CASE WHEN kind = 'sale_invoice' THEN tax_total WHEN kind = 'sale_credit_note' THEN -tax_total ELSE 0 END) as sales_tax")
            ->selectRaw("SUM(CASE WHEN kind = 'purchase_invoice' THEN tax_total WHEN kind = 'purchase_credit_note' THEN -tax_total ELSE 0 END) as purchase_tax")
            ->selectRaw("SUM(CASE WHEN kind = 'sale_invoice' AND tax_total = 0 THEN total WHEN kind = 'sale_credit_note' AND tax_total = 0 THEN -total ELSE 0 END) as zero_tax_sales")
            ->selectRaw("SUM(CASE WHEN kind = 'purchase_invoice' AND tax_total = 0 THEN total WHEN kind = 'purchase_credit_note' AND tax_total = 0 THEN -total ELSE 0 END) as zero_tax_purchases")
            ->groupByRaw('substr(issue_date, 1, 7)')
            ->orderBy('period')
            ->get()
            ->map(function ($row) use ($currency): array {
                $salesTax = (float) $row->sales_tax;
                $purchaseTax = (float) $row->purchase_tax;

                return [
                    'period' => $row->period,
                    'currency' => $currency,
                    'sales_tax' => $salesTax,
                    'purchase_tax' => $purchaseTax,
                    'net_tax_position' => $salesTax - $purchaseTax,
                    'zero_tax_sales' => (float) $row->zero_tax_sales,
                    'zero_tax_purchases' => (float) $row->zero_tax_purchases,
                ];
            });

        $rows = $rows->keyBy('period');
        $returns = DB::table('party_adjustments')->where('organization_id', $org)->where('status', 'posted')
            ->whereNotNull('return_request_id')->where('currency', $currency)
            ->where('adjustment_date', '>=', $from->toDateString())->where('adjustment_date', '<', $to->copy()->addDay()->toDateString())
            ->get(['adjustment_date', 'side', 'amount', 'return_breakdown']);
        foreach ($returns as $return) {
            $month = substr($return->adjustment_date, 0, 7);
            $row = $rows->get($month, ['period' => $month, 'currency' => $currency, 'sales_tax' => 0.0, 'purchase_tax' => 0.0, 'zero_tax_sales' => 0.0, 'zero_tax_purchases' => 0.0]);
            $tax = json_decode($return->return_breakdown, true, flags: JSON_THROW_ON_ERROR)['tax'] / 10000;
            $sale = $return->side === 'customer';
            $row[$sale ? 'sales_tax' : 'purchase_tax'] -= $tax;
            if ($tax == 0) {
                $row[$sale ? 'zero_tax_sales' : 'zero_tax_purchases'] -= (float) $return->amount;
            }
            $row['net_tax_position'] = $row['sales_tax'] - $row['purchase_tax'];
            $rows->put($month, $row);
        }
        $rows = $rows->sortKeys()->values();

        return [
            'columns' => ['period', 'currency', 'sales_tax', 'purchase_tax', 'net_tax_position', 'zero_tax_sales', 'zero_tax_purchases'],
            'rows' => $rows,
            'available_currencies' => $this->documentCurrencies(),
            'meta' => [
                'currency' => $currency,
                'sales_tax' => round((float) $rows->sum('sales_tax'), 4),
                'purchase_tax' => round((float) $rows->sum('purchase_tax'), 4),
                'net_tax_position' => round((float) $rows->sum('net_tax_position'), 4),
                'basis' => 'recorded_document_tax_not_tax_return_or_exemption_classification',
            ],
        ];
    }

    private function auditReport(Carbon $from, Carbon $to): array
    {
        $org = app(TenantContext::class)->id();

        $rows = DB::table('finance_audit_events as audit')
            ->leftJoin('users as user', 'user.id', '=', 'audit.created_by')
            ->where('audit.organization_id', $org)
            ->whereBetween('audit.created_at', [$from, $to])
            ->select([
                'audit.id',
                'audit.auditable_type',
                'audit.auditable_id',
                'audit.action',
                'audit.reason',
                'audit.before_payload',
                'audit.after_payload',
                'audit.created_at',
                'user.name as changed_by',
            ])
            ->latest('audit.id')
            ->limit(500)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'auditable_type' => $row->auditable_type,
                'auditable_id' => (int) $row->auditable_id,
                'action' => $row->action,
                'reason' => $row->reason,
                'before_payload' => $row->before_payload,
                'after_payload' => $row->after_payload,
                'changed_by' => $row->changed_by,
                'created_at' => $row->created_at,
            ]);

        return [
            'columns' => [
                'id',
                'auditable_type',
                'auditable_id',
                'action',
                'reason',
                'before_payload',
                'after_payload',
                'changed_by',
                'created_at',
            ],
            'rows' => $rows,
        ];
    }

    private function exceptionReport(Carbon $from, Carbon $to, array $exception): array
    {
        $metric = $exception['metric'] ?? 'margin';
        $operator = $exception['operator'] ?? 'lt';
        $value = (float) ($exception['value'] ?? ($metric === 'overdue_days' ? 30 : 10));

        $base = match ($metric) {
            'stock' => collect($this->stockValuation($to)['rows'])
                ->map(fn ($row) => (array) $row)
                ->map(fn ($row) => [...$row, '_metric' => (float) $row['on_hand']]),
            'discount' => collect($this->discountAnalysis($from, $to)['rows'])
                ->map(fn ($row) => (array) $row)
                ->map(fn ($row) => [...$row, '_metric' => (float) $row['discount_percent']]),
            'overdue_days' => DB::table('financial_documents as doc')
                ->leftJoin('parties as party', 'party.id', '=', 'doc.party_id')
                ->where('doc.organization_id', app(TenantContext::class)->id())
                ->where('doc.kind', 'sale_invoice')
                ->whereNotIn('doc.status', ['draft', 'voided', 'superseded'])
                ->where('doc.balance_due', '>', 0)
                ->whereNotNull('doc.due_date')
                ->whereDate('doc.due_date', '<', today())
                ->selectRaw('doc.number, doc.due_date, doc.balance_due, doc.currency')
                ->selectRaw("COALESCE(party.company_name, party.name, 'Unassigned') as customer")
                ->selectRaw('DATEDIFF(CURRENT_DATE, doc.due_date) as overdue_days')
                ->get()
                ->map(fn ($row) => [...((array) $row), '_metric' => (float) $row->overdue_days]),
            default => collect($this->profitability($from, $to, 'customer')['rows'])
                ->map(fn ($row) => [...$row, '_metric' => $row['margin_percent']]),
        };

        $passes = fn (float $candidate): bool => match ($operator) {
            'gt' => $candidate > $value,
            'gte' => $candidate >= $value,
            'lte' => $candidate <= $value,
            default => $candidate < $value,
        };

        $rows = collect($base)
            ->filter(fn ($row): bool => $row['_metric'] !== null && $passes((float) $row['_metric']))
            ->map(function ($row): array {
                $row = (array) $row;
                unset($row['_metric']);

                return $row;
            })
            ->values();

        return [
            'columns' => $rows->isEmpty() ? [] : array_keys($rows->first()),
            'rows' => $rows,
            'meta' => [
                'metric' => $metric,
                'operator' => $operator,
                'threshold' => $value,
            ],
        ];
    }

    private function topBottom(
        Carbon $from,
        Carbon $to,
        int $limit,
        string $dimension,
        string $metric,
    ): array {
        $rows = $this->analysisRows($from, $to, $dimension)->filter(fn (array $row): bool => isset($row[$metric]));
        $top = $rows
            ->sortByDesc(fn (array $row): float => (float) ($row[$metric] ?? 0))
            ->take($limit)
            ->values()
            ->map(fn (array $row): array => ['rank_type' => 'Top', ...$row]);

        $bottom = $rows
            ->sortBy(fn (array $row): float => (float) ($row[$metric] ?? 0))
            ->take($limit)
            ->values()
            ->map(fn (array $row): array => ['rank_type' => 'Bottom', ...$row]);

        return [
            'columns' => [
                'rank_type',
                'dimension',
                $metric,
                'revenue',
                'gross_profit',
                'margin_percent',
                'quantity',
            ],
            'rows' => $top->concat($bottom)->values(),
            'meta' => [
                'dimension' => $dimension,
                'metric' => $metric,
            ],
        ];
    }

    private function pareto(
        Carbon $from,
        Carbon $to,
        string $dimension,
        string $metric,
    ): array {
        $rows = $this->analysisRows($from, $to, $dimension)
            ->filter(fn (array $row): bool => isset($row[$metric]))
            ->sortByDesc(fn (array $row): float => (float) ($row[$metric] ?? 0))
            ->values();

        $total = (float) $rows->sum(fn (array $row): float => max(0, (float) ($row[$metric] ?? 0)));
        $running = 0.0;

        $out = $rows->map(function (array $row) use (&$running, $total, $metric): array {
            $running += max(0, (float) ($row[$metric] ?? 0));

            return [
                ...$row,
                'cumulative_percent' => $total == 0.0
                    ? 0
                    : ($running / $total) * 100,
            ];
        });

        $contributors = 0;
        foreach ($out as $row) {
            $contributors++;
            if ((float) $row['cumulative_percent'] >= 80) {
                break;
            }
        }

        return [
            'columns' => [
                'dimension',
                $metric,
                'cumulative_percent',
            ],
            'rows' => $out,
            'meta' => [
                'dimension' => $dimension,
                'metric' => $metric,
                'contributors_to_80' => min($contributors, $out->count()),
                'total_entities' => $out->count(),
                'contributor_percent' => $out->count() === 0
                    ? 0
                    : (min($contributors, $out->count()) / $out->count()) * 100,
            ],
        ];
    }

    private function concentrationRisk(
        Carbon $from,
        Carbon $to,
        string $dimension,
        string $metric,
    ): array {
        $rows = $this->analysisRows($from, $to, $dimension)->filter(fn (array $row): bool => isset($row[$metric]));
        $total = (float) $rows->sum(fn (array $row): float => max(0, (float) ($row[$metric] ?? 0)));

        $out = $rows
            ->map(function (array $row) use ($total, $metric): array {
                $value = max(0, (float) ($row[$metric] ?? 0));

                return [
                    'dimension' => $row['dimension'],
                    $metric => $value,
                    'share_percent' => $total == 0.0
                        ? 0
                        : ($value / $total) * 100,
                ];
            })
            ->sortByDesc('share_percent')
            ->values();

        return [
            'columns' => ['dimension', $metric, 'share_percent'],
            'rows' => $out,
            'meta' => [
                'dimension' => $dimension,
                'metric' => $metric,
                'largest_share_percent' => (float) ($out->first()['share_percent'] ?? 0),
            ],
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function analysisRows(
        Carbon $from,
        Carbon $to,
        string $dimension,
    ) {
        if ($dimension === 'supplier') {
            return collect($this->supplierPerformance($from, $to)['rows'])
                ->map(fn ($row): array => [
                    'dimension' => $row['supplier'] ?? $row->supplier ?? 'Unassigned',
                    'revenue' => (float) ($row['purchases'] ?? $row->purchases ?? 0),
                    'gross_profit' => null,
                    'margin_percent' => null,
                    'quantity' => null,
                    'discounts' => null,
                    'outstanding' => $row['outstanding'] ?? $row->outstanding ?? null,
                ])
                ->values();
        }

        return collect($this->profitability($from, $to, $dimension)['rows'])
            ->map(fn ($row): array => [
                ...((array) $row),
                'outstanding' => null,
            ])
            ->values();
    }

    private function scenario(Carbon $from, Carbon $to, array $scenario): array
    {
        $base = collect($this->profitability($from, $to, 'customer')['rows']);
        $sales = (float) $base->sum('net_revenue');
        $cost = $base->contains(fn (array $row): bool => $row['cost'] === null) ? null : (float) $base->sum('cost');
        $salesRate = 1 + ((float) ($scenario['sales_percent'] ?? 0) / 100);
        $costRate = 1 + ((float) ($scenario['cost_percent'] ?? 0) / 100);
        $fxRate = 1 + ((float) ($scenario['currency_percent'] ?? 0) / 100);
        $scenarioSales = $sales * $salesRate * $fxRate;
        $scenarioCost = $cost === null ? null : $cost * $costRate * $fxRate;

        return ['columns' => ['case', 'sales', 'cost', 'profit', 'margin_percent'], 'rows' => [
            ['case' => 'Baseline', 'sales' => $sales, 'cost' => $cost, 'profit' => $cost === null ? null : $sales - $cost, 'margin_percent' => $cost === null || $sales <= 0 ? null : (($sales - $cost) / $sales) * 100],
            ['case' => 'Scenario', 'sales' => $scenarioSales, 'cost' => $scenarioCost, 'profit' => $scenarioCost === null ? null : $scenarioSales - $scenarioCost, 'margin_percent' => $scenarioCost === null || $scenarioSales <= 0 ? null : (($scenarioSales - $scenarioCost) / $scenarioSales) * 100],
        ]];
    }

    private function cashConversionCycle(Carbon $from, Carbon $to, ?string $currency): array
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
            'available_currencies' => collect($ledger['currencies'])->merge($this->documentCurrencies())->unique()->sort()->values()->all(),
            'meta' => [
                'currency' => $currency, 'missing_cost_lines' => $missingCosts,
                'basis' => 'recorded_ledger_average_and_invoice_totals_proxy_not_audited_cash_cycle',
                'cost_basis' => 'cogs_withheld_for_missing_sales_costs_sales_returns_or_non_base_currency',
            ],
        ];
    }

    private function saveReportVersion(
        int $reportId,
        int $userId,
    ): void {
        $organizationId = app(TenantContext::class)->id();

        $report = DB::table('custom_reports')
            ->where('organization_id', $organizationId)
            ->where('id', $reportId)
            ->first();

        if (! $report) {
            return;
        }

        $version = ((int) DB::table('report_versions')
            ->where('report_id', $reportId)
            ->max('version')) + 1;

        $definition = [
            ...((array) $report),
            'columns' => json_decode($report->columns ?: '[]', true) ?: [],
            'filters' => json_decode($report->filters ?: '[]', true) ?: [],
            'configuration' => $report->configuration
                ? (json_decode($report->configuration, true) ?: null)
                : null,
            'visualization' => $report->visualization
                ? (json_decode($report->visualization, true) ?: null)
                : null,
        ];

        DB::table('report_versions')->insert([
            'organization_id' => $organizationId,
            'report_id' => $reportId,
            'created_by' => $userId,
            'version' => $version,
            'definition' => json_encode($definition, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function salesTotal(Carbon $from, Carbon $to, ?string $currency = null): float
    {
        return (float) DB::table('financial_documents')->where('organization_id', app(TenantContext::class)->id())
            ->where('kind', 'sale_invoice')->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->where('currency', SalesReportCurrency::resolve($currency))
            ->where('issue_date', '>=', $from->toDateString())
            ->where('issue_date', '<', $to->copy()->addDay()->toDateString())->sum('total');
    }

    private function canViewFeature(Request $request, string $feature): bool
    {
        $sales = 'finance.sales.view';
        $purchases = 'finance.purchases.view';
        $cash = 'finance.cash.view';
        $inventory = 'inventory.view';
        $permissions = match ($feature) {
            'period-comparison', 'sales-performance', 'discount-analysis' => [$sales],
            'variance-analysis' => [$cash, 'controls.budgets.view'],
            'profitability-explorer', 'margin-leakage', 'customer-profitability', 'product-profitability', 'scenario-reports' => [$sales, 'products.view', $inventory],
            'cash-conversion-cycle' => [$sales, $purchases, $inventory, $cash, 'products.view'],
            'receivables-movement' => [$sales, $cash, 'operations.ar_aging.view'],
            'payables-movement' => [$purchases, $cash, 'operations.ap_aging.view'],
            'aging-trend' => [$sales, $purchases, $cash, 'operations.ar_aging.view', 'operations.ap_aging.view'],
            'payment-behavior' => [$sales, $cash],
            'cashflow-forecast' => [$sales, $purchases, $cash, 'finance.automation.view'],
            'inventory-movement', 'inventory-turnover', 'dead-stock' => [$inventory, 'products.view'],
            'stock-valuation' => [$inventory, 'products.view', $sales, $purchases],
            'production-material-variance' => ['production.view', $inventory, 'products.view'],
            'staff-payroll-activity' => ['staff.view', 'staff.pay'],
            'purchase-price-variance', 'supplier-performance' => [$purchases],
            'supplier-delivery-quality' => [$purchases, 'operations.purchase_orders.view'],
            'returns-analysis' => [$sales, $purchases, 'operations.returns.view'],
            'tax-center' => [$sales, $purchases, 'finance.taxes.view'],
            'audit-report' => ['audit.center.view'],
            'exception-builder', 'top-bottom', 'pareto', 'concentration-risk' => [$sales, $purchases, $inventory, 'products.view'],
            default => null,
        };

        if ($permissions === null) {
            return false;
        }

        foreach ($permissions as $permission) {
            if (! WorkspaceFeaturePermissions::allows($request->user(), $permission)) {
                return false;
            }
        }

        return true;
    }

    private function canViewReports(Request $request): bool
    {
        return WorkspaceFeaturePermissions::allows(
            $request->user(),
            'reports.view',
        );
    }

    private function runnableFeatures(): array
    {
        return array_column(array_filter($this->catalog(), fn (array $item): bool => $item['runnable']), 'key');
    }

    private function catalog(): array
    {
        $items = [
            ['interactive-drilldown', 'Interactive Drill-Down Reports', 'تقارير الاستكشاف التفاعلي', 'builder'],
            ['pivot-builder', 'Pivot Report Builder', 'منشئ التقارير المحورية', 'builder'],
            ['formula-builder', 'Calculated Fields / Formula Builder', 'الحقول المحسوبة ومنشئ المعادلات', 'builder'],
            ['chart-builder', 'Report Chart Builder', 'منشئ الرسوم البيانية للتقارير', 'builder'],
            ['dashboard-mode', 'Report Dashboard Mode', 'لوحة التقارير التنفيذية', 'collaboration'],
            ['period-comparison', 'Period Comparison Engine', 'محرك مقارنة الفترات', 'analysis'],
            ['variance-analysis', 'Department Budget vs Recorded Outgoing Vouchers', 'موازنة الأقسام مقابل سندات الدفع المسجلة', 'analysis'],
            ['profitability-explorer', 'Profitability Explorer', 'مستكشف الربحية', 'profitability'],
            ['margin-leakage', 'Margin Leakage Report', 'تقرير تسرب هامش الربح', 'profitability'],
            ['customer-profitability', 'Customer Profitability Report', 'تقرير ربحية العملاء', 'profitability'],
            ['product-profitability', 'Product Profitability Report', 'تقرير ربحية المنتجات', 'profitability'],
            ['cash-conversion-cycle', 'Cash Conversion Cycle Report', 'تقرير دورة تحويل النقد', 'cash'],
            ['receivables-movement', 'Receivables Movement Report', 'تقرير حركة الذمم المدينة', 'cash'],
            ['payables-movement', 'Payables Movement Report', 'تقرير حركة الذمم الدائنة', 'cash'],
            ['aging-trend', 'Aging Trend Report', 'تقرير اتجاه أعمار الذمم', 'cash'],
            ['payment-behavior', 'Payment Behavior Report', 'تقرير سلوك الدفع', 'cash'],
            ['cashflow-forecast', 'Cashflow Forecast Report', 'تقرير توقع التدفق النقدي', 'cash'],
            ['inventory-movement', 'Inventory Movement Report', 'تقرير حركة المخزون', 'inventory'],
            ['dead-stock', 'Dead Stock / Slow Moving Report', 'تقرير المخزون الراكد والبطيء', 'inventory'],
            ['inventory-turnover', 'Inventory Unit Turnover', 'دوران كميات المخزون', 'inventory'],
            ['production-material-variance', 'Production material variance', 'انحراف استهلاك مواد الإنتاج', 'inventory'],
            ['staff-payroll-activity', 'Recorded payroll activity', 'حركات مستحقات ورواتب الموظفين المسجلة', 'workforce'],
            ['stock-valuation', 'Stock Value Estimate by Last Purchase Price', 'تقدير قيمة المخزون بآخر سعر شراء موثق', 'inventory'],
            ['purchase-price-variance', 'Purchase Price Variance Report', 'تقرير انحراف أسعار الشراء', 'purchasing'],
            ['supplier-performance', 'Supplier Invoice Activity', 'نشاط فواتير الموردين', 'purchasing'],
            ['supplier-delivery-quality', 'Supplier Receipt Timeliness & Quality', 'التزام الموردين بمواعيد الاستلام والجودة', 'purchasing'],
            ['sales-performance', 'Sales Performance Report', 'تقرير أداء المبيعات', 'sales'],
            ['discount-analysis', 'Discount Analysis Report', 'تقرير تحليل الخصومات', 'sales'],
            ['returns-analysis', 'Returns & Credit Notes Analysis', 'تحليل المرتجعات والإشعارات الدائنة', 'sales'],
            ['tax-center', 'Tax Report Center', 'مركز التقارير الضريبية', 'compliance'],
            ['audit-report', 'Audit Report', 'تقرير التدقيق', 'compliance'],
            ['exception-builder', 'Exception Report Builder', 'منشئ تقارير الاستثناءات', 'analysis'],
            ['top-bottom', 'Top / Bottom Analysis', 'تحليل الأعلى والأدنى', 'analysis'],
            ['pareto', 'Pareto 80/20 Report', 'تقرير باريتو 80/20', 'analysis'],
            ['concentration-risk', 'Concentration Risk Report', 'تقرير مخاطر التركّز', 'analysis'],
            ['scenario-reports', 'Scenario Reports', 'تقارير السيناريوهات', 'analysis'],
            ['snapshot-freeze', 'Report Snapshot / Freeze', 'تجميد وحفظ لقطة التقرير', 'collaboration'],
            ['annotations', 'Report Annotations', 'ملاحظات التقارير', 'collaboration'],
            ['comments', 'Report Comments & Collaboration', 'تعليقات التقارير والتعاون', 'collaboration'],
            ['approval', 'Report Approval / Sign-off', 'اعتماد التقرير والتوقيع', 'collaboration'],
            ['version-history', 'Report Version History', 'سجل نسخ التقرير', 'collaboration'],
            ['filter-presets', 'Saved Filter Presets', 'إعدادات الفلاتر المحفوظة', 'builder'],
            ['natural-language', 'Natural Language Report Search', 'البحث عن التقارير باللغة الطبيعية', 'builder'],
        ];

        return array_map(
            fn ($item, $index) => [
                'number' => $index + 1,
                'key' => $item[0],
                'title' => $item[1],
                'title_ar' => $item[2],
                'category' => $item[3],
                'runnable' => ! in_array($item[0], self::STUDIO_TOOLS, true),
            ],
            $items,
            array_keys($items),
        );
    }
}
