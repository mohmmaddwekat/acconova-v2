<?php

namespace App\Http\Controllers\Reports;

use App\Actions\Reports\SaveScheduledReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\RunScheduledReportRequest;
use App\Http\Requests\Reports\ScheduledReportRequest;
use App\Http\Requests\Reports\StoreScheduledReportRequest;
use App\Http\Requests\Reports\UpdateScheduledReportRequest;
use App\Queries\Reports\ScheduledReportsQuery;
use App\Services\Reports\ScheduledReportService;
use Illuminate\Http\JsonResponse;

class ScheduledReportController extends Controller
{
    public function index(ScheduledReportRequest $request, ScheduledReportsQuery $schedules): JsonResponse
    {
        return response()->json($schedules->overview($request->user()));
    }

    public function store(StoreScheduledReportRequest $request, SaveScheduledReport $save): JsonResponse
    {
        return response()->json(['data' => $save->create($request->schedule())], 201);
    }

    public function update(UpdateScheduledReportRequest $request, string $schedule, SaveScheduledReport $save): JsonResponse
    {
        return response()->json(['data' => $save->update($request->schedule(), $request->validated())]);
    }

    public function run(RunScheduledReportRequest $request, string $schedule, ScheduledReportService $reports): JsonResponse
    {
        return response()->json(['data' => ['run_id' => $reports->runNow($request->schedule())]], 201);
    }
}
