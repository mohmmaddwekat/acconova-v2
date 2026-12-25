<?php

namespace App\Services\Reports\Studio;

use App\Http\Controllers\Reports\ReportStudioController;
use App\Services\Reports\IncomeStatementService;
use App\Services\Reports\LegacyReportCurrencyGuard;
use App\Services\Reports\SalesReportCurrency;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Runs report studio features and drill-downs.
 */
class StudioReportRunner
{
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
        if (! in_array($feature, [...ReportStudioController::CURRENCY_FEATURES, 'audit-report', 'inventory-movement', 'inventory-turnover', 'dead-stock', 'supplier-delivery-quality', 'production-material-variance', 'staff-payroll-activity'], true)) {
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
            'period-comparison' => app(FinancialAnalysisReports::class)->periodComparison($from, $to, $data['comparison_mode'] ?? 'previous_period', $data['currency'] ?? null),
            'variance-analysis' => app(FinancialAnalysisReports::class)->varianceAnalysis($from, $to, $data['currency'] ?? null),
            'profitability-explorer' => app(FinancialAnalysisReports::class)->profitability($from, $to, $data['dimension'] ?? 'customer'),
            'margin-leakage' => app(FinancialAnalysisReports::class)->marginLeakage($from, $to),
            'customer-profitability' => app(FinancialAnalysisReports::class)->profitability($from, $to, 'customer'),
            'product-profitability' => app(FinancialAnalysisReports::class)->profitability($from, $to, 'product'),
            'cash-conversion-cycle' => app(FinancialAnalysisReports::class)->cashConversionCycle($from, $to, $data['currency'] ?? null),
            'receivables-movement' => app(FinancialAnalysisReports::class)->movementReport($from, $to, 'sale_invoice'),
            'payables-movement' => app(FinancialAnalysisReports::class)->movementReport($from, $to, 'purchase_invoice'),
            'aging-trend' => app(FinancialAnalysisReports::class)->agingTrend($from, $to),
            'payment-behavior' => app(FinancialAnalysisReports::class)->paymentBehavior($from, $to),
            'cashflow-forecast' => app(CashflowForecastReports::class)->cashflowForecast($to),
            'inventory-movement' => app(InventoryAndSupplierReports::class)->inventoryMovement($from, $to),
            'dead-stock' => app(InventoryAndSupplierReports::class)->deadStock($to),
            'inventory-turnover' => app(InventoryAndSupplierReports::class)->inventoryTurnover($from, $to),
            'production-material-variance' => app(InventoryAndSupplierReports::class)->productionMaterialVariance($from, $to),
            'staff-payroll-activity' => app(ComplianceReports::class)->staffPayrollActivity($from, $to),
            'stock-valuation' => app(InventoryAndSupplierReports::class)->stockValuation($to, $data['currency'] ?? null),
            'purchase-price-variance' => app(InventoryAndSupplierReports::class)->purchasePriceVariance($from, $to, $data['currency'] ?? null),
            'supplier-performance' => app(InventoryAndSupplierReports::class)->supplierPerformance($from, $to, $data['currency'] ?? null),
            'supplier-delivery-quality' => app(InventoryAndSupplierReports::class)->supplierDeliveryQuality($from, $to),
            'sales-performance' => app(SalesAnalysisReports::class)->salesPerformance($from, $to, $data['currency'] ?? null),
            'discount-analysis' => app(SalesAnalysisReports::class)->discountAnalysis($from, $to, $data['currency'] ?? null),
            'returns-analysis' => app(SalesAnalysisReports::class)->returnsAnalysis($from, $to, $data['currency'] ?? null),
            'tax-center' => app(ComplianceReports::class)->taxCenter($from, $to, $data['currency'] ?? null),
            'audit-report' => app(ComplianceReports::class)->auditReport($from, $to),
            'exception-builder' => app(ComplianceReports::class)->exceptionReport($from, $to, $data['exception'] ?? []),
            'top-bottom' => app(SalesAnalysisReports::class)->topBottom(
                $from,
                $to,
                (int) ($data['limit'] ?? 10),
                $data['dimension'] ?? 'customer',
                $data['metric'] ?? 'revenue',
            ),
            'pareto' => app(SalesAnalysisReports::class)->pareto(
                $from,
                $to,
                $data['dimension'] ?? 'customer',
                $data['metric'] ?? 'revenue',
            ),
            'concentration-risk' => app(SalesAnalysisReports::class)->concentrationRisk(
                $from,
                $to,
                $data['dimension'] ?? 'customer',
                $data['metric'] ?? 'revenue',
            ),
            'scenario-reports' => app(SalesAnalysisReports::class)->scenario($from, $to, $data['scenario'] ?? []),
            default => throw ValidationException::withMessages(['feature' => 'This capability is a tool, not a standalone report.']),
        };

        if (in_array($feature, ReportStudioController::CURRENCY_FEATURES, true)) {
            $result['meta']['currency_schema'] = 1;
        } elseif (isset($currency)) {
            $result['meta'] = ['currency' => $currency, ...($result['meta'] ?? [])];
        }

        if (in_array($feature, ReportStudioController::PROFIT_FEATURES, true)) {
            $result['meta']['profit_schema'] = 1;
        }

        if (in_array($feature, ReportStudioController::STOCK_EVIDENCE_FEATURES, true)) {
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

    public function canViewFeature(Request $request, string $feature): bool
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

    public function canViewReports(Request $request): bool
    {
        return WorkspaceFeaturePermissions::allows(
            $request->user(),
            'reports.view',
        );
    }

    public function runnableFeatures(): array
    {
        return array_column(array_filter($this->catalog(), fn (array $item): bool => $item['runnable']), 'key');
    }

    public function catalog(): array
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
                'runnable' => ! in_array($item[0], ReportStudioController::STUDIO_TOOLS, true),
            ],
            $items,
            array_keys($items),
        );
    }
}
