<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\CashForecastRequest;
use App\Http\Requests\Reports\ComparisonRequest;
use App\Http\Requests\Reports\DiscountReportRequest;
use App\Http\Requests\Reports\PurchaseReportRequest;
use App\Http\Requests\Reports\ReportRangeRequest;
use App\Services\Reports\CashForecastService;
use App\Services\Reports\DiscountReportService;
use App\Services\Reports\PaymentBehaviorService;
use App\Services\Reports\PeriodComparisonService;
use App\Services\Reports\ProductionReportService;
use App\Services\Reports\PurchaseReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * The plain-language reports: is this period better than the last, did my purchase prices rise, from whom do I buy,
 * who pays on time, what is coming in and out, how much discount did I give.
 */
class ReportInsightsController extends Controller
{
    public function comparison(ComparisonRequest $request, PeriodComparisonService $comparison): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfMonth());

        return response()->json(['data' => $comparison->compare($from, $to, $request->against())]);
    }

    public function purchasePrices(PurchaseReportRequest $request, PurchaseReportService $purchases): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$purchases->priceChanges($from, $to, $request->currency())]]);
    }

    public function production(ReportRangeRequest $request, ProductionReportService $production): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $production->forRange($from, $to)]);
    }

    public function suppliers(PurchaseReportRequest $request, PurchaseReportService $purchases): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$purchases->suppliers($from, $to, $request->currency())]]);
    }

    public function paymentBehavior(ReportRangeRequest $request, PaymentBehaviorService $behavior): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$behavior->customers($from, $to)]]);
    }

    public function cashForecast(CashForecastRequest $request, CashForecastService $forecast): JsonResponse
    {
        return response()->json(['data' => $forecast->forecast(CarbonImmutable::today(), $request->weeks())]);
    }

    public function discounts(DiscountReportRequest $request, DiscountReportService $discounts): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$discounts->forRange($from, $to, $request->currency())]]);
    }
}
