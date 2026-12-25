<?php

namespace App\Http\Controllers\Governance;

use App\Actions\Governance\RestoreDeletedRecord;
use App\Http\Controllers\Controller;
use App\Http\Requests\Governance\RestoreCenterRequest;
use App\Http\Requests\Governance\RestoreRecordRequest;
use App\Queries\Governance\DeletedRecordQuery;
use Illuminate\Http\JsonResponse;

/**
 * Deleted parties, products and warehouses, and bringing them back.
 */
class RestoreCenterController extends Controller
{
    public function index(RestoreCenterRequest $request, DeletedRecordQuery $deleted): JsonResponse
    {
        return response()->json([
            'data' => $deleted->restorableBy($request->user()),
            'reversible_changes_url' => '/app/audit',
        ]);
    }

    public function restore(RestoreRecordRequest $request, string $type, string $record, RestoreDeletedRecord $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), $type, (int) $record)]);
    }
}
