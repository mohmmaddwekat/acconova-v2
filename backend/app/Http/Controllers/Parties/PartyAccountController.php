<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShowPartyAccountRequest;
use App\Services\Parties\Statement\PartyOpeningBalanceWriter;
use App\Services\Parties\Statement\PartyStatementBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PartyAccountController extends Controller
{
    public function show(ShowPartyAccountRequest $request): JsonResponse
    {
        return response()->json(
            app(PartyStatementBuilder::class)->build($request->party(), $request->user(), $request->validated()),
        );
    }

    public function updateOpeningBalances(
        Request $request,
        string $party,
    ): JsonResponse {
        return app(PartyOpeningBalanceWriter::class)->updateOpeningBalances($request, $party);
    }

    public function deleteOpeningBalance(
        Request $request,
        string $party,
        string $side,
    ): Response {
        return app(PartyOpeningBalanceWriter::class)->deleteOpeningBalance($request, $party, $side);
    }
}
