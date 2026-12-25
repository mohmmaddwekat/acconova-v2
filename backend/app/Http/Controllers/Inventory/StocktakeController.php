<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\BusinessPositionRequest;
use App\Http\Requests\Inventory\SaveStocktakeRequest;
use App\Http\Requests\Inventory\SheetStocktakeRequest;
use App\Models\Stocktake;
use App\Services\Inventory\BusinessPositionReport;
use App\Services\Inventory\StocktakeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StocktakeController extends Controller
{
    public function sheet(SheetStocktakeRequest $request, StocktakeService $stocktakes): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $stocktakes->sheet($data['warehouse_id'] ?? null)]);
    }

    public function save(SaveStocktakeRequest $request, StocktakeService $stocktakes): JsonResponse
    {
        $data = $request->validated();

        $stocktakes->saveDraft($data['warehouse_id'] ?? null, $data['count_date'], $data['note'] ?? null, $data['counts'], $request->user()->id);

        return response()->json(['data' => $stocktakes->sheet($data['warehouse_id'] ?? null)]);
    }

    public function approve(Request $request, int $stocktake, StocktakeService $stocktakes): JsonResponse
    {
        $approved = $stocktakes->approve(Stocktake::findOrFail($stocktake), $request->user()->id);

        return response()->json(['data' => $stocktakes->archived($approved)]);
    }

    /**
     * The whole-business count as at today (or an earlier date).
     */
    public function position(BusinessPositionRequest $request, BusinessPositionReport $report): JsonResponse
    {
        return response()->json(['data' => $report->build($request->user(), $request->asOf())]);
    }

    public function archive(StocktakeService $stocktakes): JsonResponse
    {
        return response()->json(['data' => $stocktakes->archive()]);
    }

    public function show(int $stocktake, StocktakeService $stocktakes): JsonResponse
    {
        return response()->json(['data' => $stocktakes->archived(Stocktake::findOrFail($stocktake))]);
    }
}
