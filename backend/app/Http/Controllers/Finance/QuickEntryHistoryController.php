<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Production\CorrectProductionRun;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\QuickEntry\CorrectProductionRunRequest;
use App\Http\Requests\Finance\QuickEntry\QuickEntryHistoryRequest;
use App\Queries\Finance\QuickEntryHistoryQuery;
use Illuminate\Http\JsonResponse;

/**
 * What was already saved through quick entry, and fixing a production run from there.
 */
class QuickEntryHistoryController extends Controller
{
    public function correctProduction(CorrectProductionRunRequest $request, string $run, CorrectProductionRun $action): JsonResponse
    {
        $replacement = $action->execute($request->user(), $run, $request->validated());

        return response()->json(['data' => ['id' => $replacement->id, 'number' => $replacement->run_number]]);
    }

    public function index(QuickEntryHistoryRequest $request, QuickEntryHistoryQuery $history): JsonResponse
    {
        $result = $history->for($request->validated(), $request->user());

        if ($result['pagination'] === null) {
            return response()->json(['data' => $result['groups']]);
        }

        return response()->json(['data' => $result['groups'], 'pagination' => $result['pagination']]);
    }
}
