<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveProductionRecipeRequest;
use App\Http\Requests\ViewProductionRecipeRequest;
use App\Queries\Production\ProductionRecipeQuery;
use App\Services\Production\ProductionRecipeService;
use Illuminate\Http\JsonResponse;

class ProductionRecipeController extends Controller
{
    /**
     * Return the active Recipe and version history for one finished Product.
     */
    public function show(ViewProductionRecipeRequest $request, string $product, ProductionRecipeQuery $recipes): JsonResponse
    {
        return response()->json(['data' => $recipes->forProduct($request->product())]);
    }

    /**
     * Create a new active immutable Recipe version.
     */
    public function store(SaveProductionRecipeRequest $request, ProductionRecipeService $service, ProductionRecipeQuery $recipes): JsonResponse
    {
        $data = $request->validated();

        $recipe = $service->activate($request->product(), $data['components'], $data['notes'] ?? null, $request->user()->id);

        return response()->json(['data' => $recipes->serialize($recipe)], 201);
    }
}
