<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceLookupRequest;
use App\Http\Requests\Finance\ReferencePriceFinanceLookupRequest;
use App\Queries\Finance\ReferencePriceQuery;
use App\Services\Finance\FinanceLookupPayload;
use Illuminate\Http\JsonResponse;

/**
 * Shared pickers and defaults the finance forms load when they open.
 */
class FinanceLookupController extends Controller
{
    public function referencePrice(ReferencePriceFinanceLookupRequest $request, ReferencePriceQuery $prices): JsonResponse
    {
        $data = $request->validated();

        return response()->json($prices->for($data['kind'], (int) $data['party_id'], (int) $data['product_id']));
    }

    public function __invoke(FinanceLookupRequest $request, FinanceLookupPayload $lookups): JsonResponse
    {
        return response()->json($lookups->for($request->user()));
    }
}
