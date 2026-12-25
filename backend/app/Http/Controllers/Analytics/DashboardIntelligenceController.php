<?php

namespace App\Http\Controllers\Analytics;

use App\Actions\Analytics\DeleteKpiTarget;
use App\Actions\Analytics\RecordDashboardVisit;
use App\Actions\Analytics\SaveDashboardPreferences;
use App\Actions\Analytics\UpdateKpiTarget;
use App\Actions\Analytics\UpsertKpiTarget;
use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\DeleteKpiTargetRequest;
use App\Http\Requests\Analytics\KpiTargetRequest;
use App\Http\Requests\Analytics\UpdateDashboardPreferencesRequest;
use App\Http\Resources\KpiTargetResource;
use App\Queries\Analytics\DashboardOverviewQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardIntelligenceController extends Controller
{
    public function index(
        Request $request,
        DashboardOverviewQuery $overview,
        RecordDashboardVisit $visit,
    ): JsonResponse {
        $data = $overview->build($request);
        $visit->execute($request->user());

        return response()->json(['data' => $data]);
    }

    public function updatePreferences(
        UpdateDashboardPreferencesRequest $request,
        SaveDashboardPreferences $action,
    ): JsonResponse {
        return response()->json(['data' => $action->execute($request->user(), $request->validated())]);
    }

    public function storeTarget(KpiTargetRequest $request, UpsertKpiTarget $action): JsonResponse
    {
        [$target, $created] = $action->execute($request->user(), $request->target());

        return (new KpiTargetResource($target))->response()->setStatusCode($created ? 201 : 200);
    }

    public function updateTarget(KpiTargetRequest $request, string $target, UpdateKpiTarget $action): KpiTargetResource
    {
        return new KpiTargetResource($action->execute((int) $target, $request->target()));
    }

    public function deleteTarget(DeleteKpiTargetRequest $request, string $target, DeleteKpiTarget $action): JsonResponse
    {
        $action->execute((int) $target);

        return response()->json(['ok' => true]);
    }
}
