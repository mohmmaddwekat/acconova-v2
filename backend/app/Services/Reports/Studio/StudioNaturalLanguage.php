<?php

namespace App\Services\Reports\Studio;

use App\Http\Controllers\Reports\ReportStudioController;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Natural language report queries and snapshots.
 */
class StudioNaturalLanguage
{
    public function naturalLanguage(Request $request): JsonResponse
    {
        abort_unless(app(StudioReportRunner::class)->canViewReports($request), 403);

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
        abort_unless(app(StudioReportRunner::class)->canViewReports($request), 403);
        $data = $request->validate([
            'report_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:180'],
            'as_of_date' => ['required', 'date'],
            'definition' => ['required', 'array'],
            'payload' => ['required', 'array'],
        ]);

        $feature = $data['definition']['feature'] ?? null;
        abort_unless(is_string($feature) && $feature === ($data['payload']['feature'] ?? null)
            && app(StudioReportRunner::class)->canViewFeature($request, $feature), 403);
        if (in_array($feature, ReportStudioController::CURRENCY_FEATURES, true) && ($data['payload']['meta']['currency_schema'] ?? null) !== 1) {
            throw ValidationException::withMessages(['payload' => 'Run the currency-aware report again before saving. / أعد تشغيل التقرير بالعملة قبل الحفظ.']);
        }

        if (in_array($feature, ReportStudioController::PROFIT_FEATURES, true) && ($data['payload']['meta']['profit_schema'] ?? null) !== 1) {
            throw ValidationException::withMessages(['payload' => 'Run the report again before saving. / أعد تشغيل التقرير قبل الحفظ.']);
        }

        if (in_array($feature, ReportStudioController::STOCK_EVIDENCE_FEATURES, true) && ($data['payload']['meta']['stock_evidence_schema'] ?? null) !== 1) {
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
}
