<?php

namespace App\Http\Controllers\Products;

use App\Actions\Products\BulkEditProducts;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkEditProductsRequest;
use Illuminate\Http\JsonResponse;

class ProductBulkEditController extends Controller
{
    public function __invoke(BulkEditProductsRequest $request, BulkEditProducts $bulkEdit): JsonResponse
    {
        $changes = $request->changes();
        $affected = $bulkEdit->execute($request->user(), $request->validated('product_ids'), $changes);

        return response()->json(['data' => ['affected' => $affected, 'changes' => $changes]]);
    }
}
