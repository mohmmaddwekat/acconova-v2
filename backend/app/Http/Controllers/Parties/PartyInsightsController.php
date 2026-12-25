<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\ViewPartyRequest;
use App\Queries\Parties\PartyInsightsQuery;
use Illuminate\Http\JsonResponse;

class PartyInsightsController extends Controller
{
    /**
     * One permission-aware 360-degree commercial view for a party.
     */
    public function __invoke(ViewPartyRequest $request, string $party, PartyInsightsQuery $insights): JsonResponse
    {
        return response()->json(['data' => $insights->build($request->party())]);
    }
}
