<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\PartyCollectionsRequest;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Parties\PartyCollectionsStatement;
use Illuminate\Http\JsonResponse;

/**
 * Overdue balance, aging, promises, follow-ups and pending cheques of one party on one side.
 * The cheque and last-payment details also need cash view.
 */
class PartyCollectionsController extends Controller
{
    public function __invoke(PartyCollectionsRequest $request, int $party, PartyCollectionsStatement $statement): JsonResponse
    {
        $result = $statement->forParty($request->party(), $request->side(), $request->asOf());

        if (! FinanceAuthorization::allows($request->user(), 'finance.cash.view')) {
            $result['cheques'] = null;
            $result['summary']['last_payment'] = null;
            $result['summary']['days_since_last_payment'] = null;
        }

        return response()->json(['data' => $result]);
    }
}
