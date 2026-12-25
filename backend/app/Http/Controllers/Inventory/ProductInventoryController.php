<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustStockRequest;
use App\Http\Requests\RecordOpeningStockRequest;
use App\Http\Requests\ShowInventoryProductRequest;
use App\Http\Requests\TransferStockRequest;
use App\Http\Requests\UpdateInventorySettingsRequest;
use App\Models\Product;
use App\Queries\Inventory\ProductInventoryDetailQuery;
use App\Services\Inventory\InventoryStockService;
use Illuminate\Http\JsonResponse;

/**
 * One product's stock: live balances and history, tracking settings, opening stock, adjustments and transfers.
 * Every change answers with the refreshed detail the drawer shows.
 */
class ProductInventoryController extends Controller
{
    public function __construct(private ProductInventoryDetailQuery $detail) {}

    public function show(ShowInventoryProductRequest $request): JsonResponse
    {
        return $this->respond($request->product());
    }

    /**
     * Update inventory tracking and low-stock configuration.
     */
    public function updateSettings(UpdateInventorySettingsRequest $request, InventoryStockService $inventory): JsonResponse
    {
        $data = $request->validated();

        return $this->respond($inventory->updateSettings($request->product(), (bool) $data['track_inventory'], $data['low_stock_threshold'] ?? null, $request->user()->id));
    }

    public function opening(RecordOpeningStockRequest $request, InventoryStockService $inventory): JsonResponse
    {
        $data = $request->validated();

        $inventory->recordOpeningStock($request->product(), (int) $data['warehouse_id'], (string) $data['quantity'], $data['note'] ?? null, $request->user()->id);

        return $this->respond($request->product());
    }

    /**
     * Apply one signed manual stock adjustment.
     */
    public function adjust(AdjustStockRequest $request, InventoryStockService $inventory): JsonResponse
    {
        $data = $request->validated();

        $inventory->adjustStock($request->product(), (int) $data['warehouse_id'], (string) $data['quantity'], $data['note'] ?? null, $request->user()->id);

        return $this->respond($request->product());
    }

    /**
     * Transfer stock between two active warehouses atomically.
     */
    public function transfer(TransferStockRequest $request, InventoryStockService $inventory): JsonResponse
    {
        $data = $request->validated();

        $inventory->transferStock($request->product(), (int) $data['source_warehouse_id'], (int) $data['destination_warehouse_id'], (string) $data['quantity'], $data['note'] ?? null, $request->user()->id);

        return $this->respond($request->product());
    }

    private function respond(Product $product): JsonResponse
    {
        return response()->json(['data' => $this->detail->detail($product)]);
    }
}
