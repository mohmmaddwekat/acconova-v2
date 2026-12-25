<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\AgingReportRequest;
use App\Http\Requests\Reports\CashBoxAuditRequest;
use App\Http\Requests\Reports\CashBoxReportRequest;
use App\Http\Requests\Reports\ConfirmCashEndorsementRequest;
use App\Http\Requests\Reports\CorrectPhysicalCashRequest;
use App\Http\Requests\Reports\LegacyManagementRangeRequest;
use App\Http\Requests\Reports\ProfitabilityRequest;
use App\Http\Requests\Reports\SalesReportRequest;
use App\Services\Reports\ReportOverviewService;
use App\Services\Reports\SalesReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class ReportOverviewController extends Controller
{
    /**
     * The numbers at the top of the reports home: the period against the one before it, and where the business
     * stands today (what customers owe, what is owed to suppliers, the stock).
     */
    public function overview(LegacyManagementRangeRequest $request, ReportOverviewService $reports): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfMonth());

        return response()->json(['data' => $reports->overview($from, $to)]);
    }

    public function cashBox(CashBoxReportRequest $request, ReportOverviewService $reports): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfMonth());

        return response()->json(['data' => $reports->cashBox($request->user(), $from, $to)]);
    }

    public function confirmPhysicalCash(CorrectPhysicalCashRequest $request, int $movement, ReportOverviewService $reports): JsonResponse
    {
        $reports->confirmPhysicalCash($request->user(), $movement, $request->validated());

        return response()->json(['data' => ['saved' => true]]);
    }

    public function confirmCashEndorsement(ConfirmCashEndorsementRequest $request, ReportOverviewService $reports): JsonResponse
    {
        $reports->confirmCashEndorsement($request->user(), (int) $request->validated('receipt_id'), (int) $request->validated('payment_id'));

        return response()->json(['data' => ['saved' => true]]);
    }

    public function cashBoxAudit(CashBoxAuditRequest $request, ReportOverviewService $reports): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $reports->cashBoxAudit($from, $to)]);
    }

    public function incomeStatement(LegacyManagementRangeRequest $request, ReportOverviewService $reports): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $reports->incomeStatement($request->user(), $from, $to)]);
    }

    /** Profit by product or by customer, best first. */
    public function profitability(ProfitabilityRequest $request, ReportOverviewService $reports): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $reports->profitability($request->dimension(), $from, $to)]);
    }

    public function sales(SalesReportRequest $request, SalesReportService $sales): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), ...$sales->forRange($from, $to, $request->currency())]]);
    }

    /**
     * Who owes us (customers) or whom we owe (suppliers), by how old the debt is.
     */
    public function aging(AgingReportRequest $request, ReportOverviewService $reports): JsonResponse
    {
        return response()->json(['data' => $reports->aging($request->side())]);
    }
}
