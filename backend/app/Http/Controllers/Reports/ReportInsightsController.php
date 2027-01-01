<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\CashForecastService;
use App\Services\Reports\DiscountReportService;
use App\Services\Reports\PaymentBehaviorService;
use App\Services\Reports\PeriodComparisonService;
use App\Services\Reports\ProductionReportService;
use App\Services\Reports\PurchaseReportService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The plain-language reports: is this period better than the last, did my purchase prices rise, from whom do I buy,
 * who pays on time, what is coming in and out, how much discount did I give.
 */
class ReportInsightsController extends Controller
{
    use ResolvesReportRange;

    public function comparison(Request $request, PeriodComparisonService $comparison): JsonResponse
    {
        $this->authorizeReports($request);
        $this->authorizeLegacyManagementSources($request);

        $against = $request->validate(['against' => ['nullable', 'in:previous,last_year']])['against'] ?? 'previous';
        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfMonth());

        return response()->json(['data' => $comparison->compare($from, $to, $against)]);
    }

    public function purchasePrices(Request $request, PurchaseReportService $purchases): JsonResponse
    {
        $this->authorizeReports($request);
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.purchases.view');
        $currency = $request->validate(['currency' => ['nullable', 'regex:/^[A-Z]{3}$/']])['currency'] ?? null;

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$purchases->priceChanges($from, $to, $currency)]]);
    }

    public function production(Request $request, ProductionReportService $production): JsonResponse
    {
        $this->authorizeReports($request);

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $production->forRange($from, $to)]);
    }

    public function suppliers(Request $request, PurchaseReportService $purchases): JsonResponse
    {
        $this->authorizeReports($request);
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.purchases.view');
        $currency = $request->validate(['currency' => ['nullable', 'regex:/^[A-Z]{3}$/']])['currency'] ?? null;

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$purchases->suppliers($from, $to, $currency)]]);
    }

    public function paymentBehavior(Request $request, PaymentBehaviorService $behavior): JsonResponse
    {
        $this->authorizeReports($request);

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$behavior->customers($from, $to)]]);
    }

    public function cashForecast(Request $request, CashForecastService $forecast): JsonResponse
    {
        $this->authorizeReports($request);

        $this->authorizeLegacyManagementSources($request);
        $weeks = (int) ($request->validate(['weeks' => ['nullable', 'integer', 'min:1', 'max:26']])['weeks'] ?? 8);

        return response()->json(['data' => $forecast->forecast(CarbonImmutable::today(), $weeks)]);
    }

    public function discounts(Request $request, DiscountReportService $discounts): JsonResponse
    {
        $this->authorizeReports($request);
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.sales.view');
        $currency = $request->validate(['currency' => ['nullable', 'regex:/^[A-Z]{3}$/']])['currency'] ?? null;

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$discounts->forRange($from, $to, $currency)]]);
    }
}
