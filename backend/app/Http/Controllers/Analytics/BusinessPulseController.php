<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Queries\Analytics\PulseBriefQuery;
use App\Services\Analytics\Pulse\PulseAnomalies;
use App\Services\Analytics\Pulse\PulseCashflowAndFollowUps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessPulseController extends Controller
{
    public function brief(
        Request $request,
        PulseBriefQuery $brief,
    ): JsonResponse {
        return response()->json(['data' => $brief->forUser($request->user())]);
    }

    public function followUps(
        Request $request,
    ): JsonResponse {
        return app(PulseCashflowAndFollowUps::class)->followUps($request);
    }

    public function cashflow(
        Request $request,
    ): JsonResponse {
        return app(PulseCashflowAndFollowUps::class)->cashflow($request);
    }

    public function anomalies(
        Request $request,
    ): JsonResponse {
        return app(PulseAnomalies::class)->anomalies($request);
    }
}
