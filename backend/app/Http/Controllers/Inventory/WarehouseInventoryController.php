<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShowWarehouseInventoryRequest;
use App\Queries\Inventory\WarehouseStockQuery;
use Illuminate\Http\JsonResponse;

class WarehouseInventoryController extends Controller
{
    /**
     * The physical products and balances inside one warehouse, searchable and capped so a large catalog stays a bounded payload.
     */
    public function __invoke(ShowWarehouseInventoryRequest $request, WarehouseStockQuery $stock): JsonResponse
    {
        return response()->json(['data' => $stock->forWarehouse($request->warehouse(), $request->validated()['search'] ?? null)]);
    }
}
