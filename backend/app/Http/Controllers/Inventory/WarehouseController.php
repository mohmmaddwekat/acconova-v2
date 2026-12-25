<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteWarehouseRequest;
use App\Http\Requests\ForceDeleteWarehouseRequest;
use App\Http\Requests\IndexWarehouseRequest;
use App\Http\Requests\RestoreWarehouseRequest;
use App\Http\Requests\SetDefaultWarehouseRequest;
use App\Http\Requests\StoreWarehouseRequest;
use App\Http\Requests\UpdateWarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\Warehouse;
use App\Queries\Inventory\WarehouseListQuery;
use App\Services\Inventory\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class WarehouseController extends Controller
{
    public function __construct(private WarehouseListQuery $list) {}

    /**
     * Current-organization warehouses by lifecycle state.
     */
    public function index(IndexWarehouseRequest $request): AnonymousResourceCollection
    {
        return WarehouseResource::collection($this->list->list($request->string('status', 'active')->toString()));
    }

    public function store(StoreWarehouseRequest $request, WarehouseService $warehouses): JsonResponse
    {
        return $this->resource($warehouses->create($request->validated()))->response()->setStatusCode(201);
    }

    /**
     * Rename one active warehouse.
     */
    public function update(UpdateWarehouseRequest $request, WarehouseService $warehouses): JsonResponse
    {
        return $this->resource($warehouses->update($request->warehouse(), $request->validated()))->response();
    }

    /**
     * Promote one active warehouse to workspace default.
     */
    public function makeDefault(SetDefaultWarehouseRequest $request, WarehouseService $warehouses): JsonResponse
    {
        return $this->resource($warehouses->makeDefault($request->warehouse()))->response();
    }

    /**
     * Archive one warehouse when its stock lifecycle allows it.
     */
    public function destroy(DeleteWarehouseRequest $request, WarehouseService $warehouses): Response
    {
        $warehouses->archive($request->warehouse());

        return response()->noContent();
    }

    public function restore(RestoreWarehouseRequest $request, WarehouseService $warehouses): JsonResponse
    {
        return $this->resource($warehouses->restore($request->warehouse()))->response();
    }

    /**
     * Permanently delete one archived, empty, history-free warehouse.
     */
    public function forceDestroy(ForceDeleteWarehouseRequest $request, WarehouseService $warehouses): Response
    {
        $warehouses->forceDelete($request->warehouse());

        return response()->noContent();
    }

    private function resource(Warehouse $warehouse): WarehouseResource
    {
        return new WarehouseResource($this->list->withCounters($warehouse));
    }
}
