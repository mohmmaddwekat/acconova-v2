<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ProcurementReportPageRequest;
use App\Http\Requests\Reports\ProcurementReportRequest;
use App\Queries\Reports\ProcurementReportQuery;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProcurementReportController extends Controller
{
    public function page(ProcurementReportPageRequest $request): Response
    {
        return Inertia::render('Reports/Procurement');
    }

    public function index(ProcurementReportRequest $request, ProcurementReportQuery $report): JsonResponse
    {
        return response()->json(['data' => $report->forRange($request->validated())]);
    }
}
