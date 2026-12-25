<?php

namespace App\Http\Controllers\Parties;

use App\Actions\Parties\BulkEditParties;
use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\BulkEditPartiesRequest;
use Illuminate\Http\JsonResponse;

class PartyBulkEditController extends Controller
{
    public function __invoke(BulkEditPartiesRequest $request, BulkEditParties $bulkEdit): JsonResponse
    {
        $changes = $request->changes();
        $affected = $bulkEdit->execute($request->user(), $request->validated('party_ids'), $changes);

        return response()->json(['data' => ['affected' => $affected, 'changes' => $changes]]);
    }
}
