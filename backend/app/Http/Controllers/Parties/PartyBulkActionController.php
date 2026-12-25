<?php

namespace App\Http\Controllers\Parties;

use App\Actions\Parties\BulkPartyAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkPartyActionRequest;
use App\Models\Party;
use App\Services\Governance\BulkActionLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PartyBulkActionController extends Controller
{
    /**
     * Authorize every selected party, then run one atomic bulk lifecycle operation and log it.
     */
    public function __invoke(BulkPartyActionRequest $request, BulkPartyAction $bulkPartyAction, BulkActionLog $log): JsonResponse
    {
        $action = $request->validated('action');
        $parties = $request->parties();
        $ability = $action === 'restore' ? 'restore' : 'delete';

        $parties->each(fn (Party $party) => Gate::authorize($ability, $party));

        $affected = $bulkPartyAction->execute($parties, $action);

        $log->record($request->user(), 'party', 'bulk_'.$action, $affected, $parties->pluck('id'));

        return response()->json(['data' => ['action' => $action, 'affected' => $affected]]);
    }
}
