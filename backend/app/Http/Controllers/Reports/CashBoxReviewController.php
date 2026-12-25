<?php

namespace App\Http\Controllers\Reports;

use App\Actions\Reports\ConvertCashReviewAdjustments;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\CashBoxReviewRequest;
use App\Http\Requests\Reports\ConvertCashReviewBatchRequest;
use App\Http\Requests\Reports\ConvertCashReviewRequest;
use App\Queries\Reports\CashBoxReviewQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class CashBoxReviewController extends Controller
{
    public function index(CashBoxReviewRequest $request, CashBoxReviewQuery $review): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $review->statement($request->user(), $from, $to, $request->validated())]);
    }

    public function convert(ConvertCashReviewRequest $request, int $adjustment, ConvertCashReviewAdjustments $convert): JsonResponse
    {
        $movement = $convert->one($request->user(), $adjustment, $request->validated());

        return response()->json(['data' => ['id' => $movement->id, 'number' => $movement->number]]);
    }

    public function convertBatch(ConvertCashReviewBatchRequest $request, ConvertCashReviewAdjustments $convert): JsonResponse
    {
        $converted = $convert->many($request->user(), $request->validated());

        return response()->json(['data' => ['count' => count($converted), 'movements' => $converted]]);
    }
}
