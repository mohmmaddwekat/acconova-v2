<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\CreateInventoryTransferRequest;
use App\Actions\Inventory\TransitionInventoryTransfer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreInventoryTransferWorkflowRequest;
use App\Http\Requests\Inventory\Transfer\IndexInventoryTransfersRequest;
use App\Http\Requests\Inventory\Transfer\TransitionInventoryTransferRequest;
use App\Queries\Inventory\InventoryTransferQuery;
use Illuminate\Http\JsonResponse;

/**
 * Requests to move stock between warehouses: ask, approve, ship, receive.
 */
class InventoryTransferWorkflowController extends Controller
{
    public function index(IndexInventoryTransfersRequest $request, InventoryTransferQuery $transfers): JsonResponse
    {
        return response()->json([
            'data' => $transfers->list($request->status()),
            'options' => $transfers->options(),
        ]);
    }

    public function store(StoreInventoryTransferWorkflowRequest $request, CreateInventoryTransferRequest $action): JsonResponse
    {
        return response()->json(['data' => ['id' => $action->execute($request->user(), $request->validated()), 'status' => 'requested']], 201);
    }

    public function transition(TransitionInventoryTransferRequest $request, string $transfer, TransitionInventoryTransfer $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), (int) $transfer, $request->validated('action'))]);
    }
}
