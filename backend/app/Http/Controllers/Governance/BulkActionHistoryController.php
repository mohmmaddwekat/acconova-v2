<?php

namespace App\Http\Controllers\Governance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governance\BulkActionHistoryRequest;
use App\Queries\Governance\BulkActionHistoryQuery;
use App\Queries\Governance\OrganizationMemberQuery;
use Illuminate\Http\JsonResponse;

class BulkActionHistoryController extends Controller
{
    public function index(BulkActionHistoryRequest $request, BulkActionHistoryQuery $history, OrganizationMemberQuery $members): JsonResponse
    {
        return response()->json([
            'data' => $history->search($request->validated()),
            'filters' => ['users' => $members->options()],
        ]);
    }
}
