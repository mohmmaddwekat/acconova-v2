<?php

namespace App\Http\Controllers\Operations;

use App\Actions\Operations\RecordServiceOperation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\ServiceOperationHistoryRequest;
use App\Http\Requests\StoreServiceOperationRequest;
use App\Http\Resources\ServiceOperationResource;
use App\Models\ServiceOperation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServiceOperationController extends Controller
{
    /**
     * Immutable service history, including archived catalog items.
     */
    public function index(ServiceOperationHistoryRequest $request, string $product): AnonymousResourceCollection
    {
        return ServiceOperationResource::collection(
            ServiceOperation::query()->where('product_id', $request->catalogItem()->id)->latest('id')->paginate($request->perPage()),
        );
    }

    /**
     * Record customer or supplier quantities and prices without changing stock.
     */
    public function store(StoreServiceOperationRequest $request, string $product, RecordServiceOperation $operations): JsonResponse
    {
        return (new ServiceOperationResource($operations->execute($request->user(), $product, $request->validated())))->response()->setStatusCode(201);
    }
}
