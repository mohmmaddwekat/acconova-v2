<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\InventoryOverviewRequest;
use App\Http\Resources\StockMovementResource;
use App\Queries\Inventory\InventoryOverviewQuery;
use Illuminate\Http\JsonResponse;

class InventoryOverviewController extends Controller
{
    /**
     * A tenant-scoped inventory operating summary.
     */
    public function __invoke(InventoryOverviewRequest $request, InventoryOverviewQuery $overview): JsonResponse
    {
        return response()->json(['data' => [
            'metrics' => $overview->metrics(),
            'recent_movements' => StockMovementResource::collection($overview->recentMovements())->resolve(),
        ]]);
    }
}
