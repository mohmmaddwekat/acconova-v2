<?php

namespace App\Http\Controllers\Parties;

use App\Actions\Parties\DeletePartyPrice;
use App\Actions\Parties\SavePartyPrice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\ManagePartyPriceRequest;
use App\Http\Requests\Parties\PartyPriceRequest;
use App\Http\Requests\Parties\SavePartyPriceRequest;
use App\Queries\Parties\PartyPriceQuery;
use Illuminate\Http\JsonResponse;

/**
 * Per-party special prices for products.
 */
class PartyPricingController extends Controller
{
    public function index(PartyPriceRequest $request, string $party, PartyPriceQuery $prices): JsonResponse
    {
        return response()->json(['data' => $prices->list($request->party())]);
    }

    public function store(SavePartyPriceRequest $request, string $party, SavePartyPrice $action): JsonResponse
    {
        $action->execute($request->user(), $request->party(), $request->validated());

        return response()->json(['ok' => true], 201);
    }

    public function suggestions(PartyPriceRequest $request, string $party, PartyPriceQuery $prices): JsonResponse
    {
        return response()->json(['data' => $prices->suggestions($request->party())]);
    }

    public function destroy(ManagePartyPriceRequest $request, string $party, string $product, DeletePartyPrice $action): JsonResponse
    {
        $action->execute($request->party(), (int) $product);

        return response()->json(['ok' => true]);
    }
}
