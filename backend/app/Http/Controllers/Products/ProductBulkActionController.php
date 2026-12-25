<?php

namespace App\Http\Controllers\Products;

use App\Actions\Products\BulkProductAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkProductActionRequest;
use App\Models\Product;
use App\Services\Governance\BulkActionLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ProductBulkActionController extends Controller
{
    /**
     * Authorize every selected Product before applying one atomic lifecycle operation.
     */
    public function __invoke(BulkProductActionRequest $request, BulkProductAction $bulkProductAction, BulkActionLog $log): JsonResponse
    {
        $action = $request->validated('action');
        $products = $request->products();
        $ability = $action === 'restore' ? 'restore' : 'delete';

        $products->each(fn (Product $product) => Gate::authorize($ability, $product));

        $affected = $bulkProductAction->execute($products, $action);

        $log->record($request->user(), 'product', 'bulk_'.$action, $affected, $products->pluck('id'));

        return response()->json(['data' => ['action' => $action, 'affected' => $affected]]);
    }
}
