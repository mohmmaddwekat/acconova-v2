<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\SaveSavingsEntry;
use App\Actions\Finance\SaveSavingsGroup;
use App\Actions\Finance\VoidSavingsEntry;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Funds\FundsRequest;
use App\Http\Requests\Finance\Funds\IndexSavingsGroupsRequest;
use App\Http\Requests\Finance\Funds\SaveSavingsEntryRequest;
use App\Http\Requests\Finance\Funds\SaveSavingsGroupRequest;
use App\Queries\Finance\FinanceSavingsQuery;
use App\Services\Finance\FundsWorkspace;
use Illuminate\Http\JsonResponse;

/**
 * Savings groups (جمعيات): contributions and payouts.
 */
class FinanceSavingsController extends Controller
{
    public function index(IndexSavingsGroupsRequest $request, FinanceSavingsQuery $savings, FundsWorkspace $workspace): JsonResponse
    {
        $groupId = $request->validated('group_id');

        return response()->json(['data' => [
            'groups' => $savings->groupBalances(),
            'entries' => $savings->entriesPage($groupId !== null ? (int) $groupId : null),
            'currency' => $workspace->currency(),
            'can_manage' => FundsWorkspace::canManage($request->user()),
        ]]);
    }

    public function saveGroup(SaveSavingsGroupRequest $request, SaveSavingsGroup $action, ?int $group = null): JsonResponse
    {
        return response()->json(['data' => ['id' => $action->execute($request->validated(), $group)]]);
    }

    public function saveEntry(SaveSavingsEntryRequest $request, SaveSavingsEntry $action, ?int $entry = null): JsonResponse
    {
        return response()->json(['data' => ['id' => $action->execute($request->user(), $request->validated(), $entry)]]);
    }

    public function voidEntry(FundsRequest $request, VoidSavingsEntry $action, int $entry): JsonResponse
    {
        $action->execute($request->user(), $entry);

        return response()->json(['data' => ['voided' => true]]);
    }
}
