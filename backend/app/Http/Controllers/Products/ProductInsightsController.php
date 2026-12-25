<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Queries\Products\ProductInsightsQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProductInsightsController extends Controller
{
    /**
     * Return Product 360 commercial, customer and inventory analytics.
     */
    public function __invoke(Request $request, string $product, ProductInsightsQuery $insights): JsonResponse
    {
        $record = Product::withTrashed()->findOrFail($product);

        Gate::authorize('view', $record);

        return response()->json($insights->forProduct($record));
    }
}
