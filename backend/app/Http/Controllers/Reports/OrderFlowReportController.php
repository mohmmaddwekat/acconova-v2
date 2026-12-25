<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\OrderFlowReportPageRequest;
use App\Http\Requests\Reports\OrderFlowReportRequest;
use App\Services\Reports\OrderFlowReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class OrderFlowReportController extends Controller
{
    public function page(OrderFlowReportPageRequest $request, string $side): Response
    {
        return Inertia::render('Reports/OrderFlow', ['side' => $side]);
    }

    public function index(OrderFlowReportRequest $request, string $side, OrderFlowReportService $report): JsonResponse
    {
        $dates = $request->validated();

        return response()->json(['data' => $report->forRange(
            $side === 'sales' ? 'sales_order' : 'purchase_order',
            CarbonImmutable::parse($dates['from']),
            CarbonImmutable::parse($dates['to']),
        )]);
    }
}
