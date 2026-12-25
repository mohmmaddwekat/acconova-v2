<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\CashFlowForecastRequest;
use App\Services\Finance\CashFlowForecastService;
use Illuminate\Http\JsonResponse;

/**
 * The dated cash forecast: confirmed money, expected receipts and pending
 * cheques are returned separately.
 */
class CashFlowForecastController extends Controller
{
    public function show(CashFlowForecastRequest $request, CashFlowForecastService $service): JsonResponse
    {
        $input = $request->validated();

        return response()->json(['data' => $service->forecast(
            (int) ($input['horizon_days'] ?? 60),
            (int) ($input['delay_days'] ?? 30),
            $input['currency'] ?? null,
        )]);
    }
}
