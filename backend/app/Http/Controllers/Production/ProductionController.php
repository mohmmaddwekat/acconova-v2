<?php

namespace App\Http\Controllers\Production;

use App\Actions\Production\RecordProduction;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordProductionRequest;
use App\Http\Requests\ViewProductionHistoryRequest;
use App\Http\Resources\ProductionResource;
use App\Queries\Production\ProductionHistoryQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductionController extends Controller
{
    /**
     * Return immutable production history for one finished Product.
     */
    public function index(ViewProductionHistoryRequest $request, string $product, ProductionHistoryQuery $history): AnonymousResourceCollection
    {
        return ProductionResource::collection($history->forProduct($request->product()));
    }

    /**
     * Record one recipe-driven production batch atomically.
     */
    public function store(RecordProductionRequest $request, string $product, RecordProduction $record): JsonResponse
    {
        $movement = $record->execute($request->user(), $request->product(), $request->validated());

        return (new ProductionResource($movement))->response()->setStatusCode(201);
    }
}
