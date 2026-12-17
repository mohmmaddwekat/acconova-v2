<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\OrderFlowReportService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OrderFlowReportController extends Controller
{
    public function page(Request $request, string $side): Response
    {
        $this->authorizeReport($request, $side);

        return Inertia::render('Reports/OrderFlow', ['side' => $side]);
    }

    public function index(Request $request, string $side, OrderFlowReportService $report): JsonResponse
    {
        $this->authorizeReport($request, $side);
        $dates = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return response()->json(['data' => $report->forRange(
            $side === 'sales' ? 'sales_order' : 'purchase_order',
            CarbonImmutable::parse($dates['from']),
            CarbonImmutable::parse($dates['to']),
        )]);
    }

    private function authorizeReport(Request $request, string $side): void
    {
        abort_unless(in_array($side, ['sales', 'purchases'], true), 404);
        WorkspaceFeaturePermissions::authorize($request->user(), 'reports.view');
        WorkspaceFeaturePermissions::authorize($request->user(), $side === 'sales' ? 'operations.sales_orders.view' : 'operations.purchase_orders.view');
    }
}
