<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Period\AccountingPeriodRequest;
use App\Http\Requests\Finance\Period\CloseAccountingPeriodRequest;
use App\Http\Requests\Finance\Period\ManageAccountingPeriodRequest;
use App\Http\Requests\Finance\Period\ReopenAccountingPeriodRequest;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\YearCloseService;
use Illuminate\Http\JsonResponse;

/**
 * Month-end review and closing of the books.
 */
class AccountingPeriodController extends Controller
{
    public function year(ManageAccountingPeriodRequest $request, YearCloseService $service, int $year): JsonResponse
    {
        return response()->json(['data' => $service->review($year)]);
    }

    public function closeYear(ManageAccountingPeriodRequest $request, YearCloseService $service, int $year): JsonResponse
    {
        $request->validate(['confirm_year' => ['required', 'in:'.$year]]);

        return response()->json(['data' => $service->close($year, $request->user()->id)]);
    }

    public function index(AccountingPeriodRequest $request, AccountingPeriodService $periods): JsonResponse
    {
        return response()->json(['data' => [
            'months' => $periods->months(),
            'can_manage' => ManageAccountingPeriodRequest::canManage(),
        ]]);
    }

    public function review(AccountingPeriodRequest $request, AccountingPeriodService $periods, string $month): JsonResponse
    {
        return response()->json(['data' => $periods->review($month)]);
    }

    public function close(CloseAccountingPeriodRequest $request, AccountingPeriodService $periods, string $month): JsonResponse
    {
        $periods->close($month, (int) $request->user()->id, (bool) $request->validated('acknowledge_open_items', false));

        return response()->json(['data' => $periods->review($month)]);
    }

    public function reopen(ReopenAccountingPeriodRequest $request, AccountingPeriodService $periods, string $month): JsonResponse
    {
        $periods->reopen($month, (int) $request->user()->id, $request->validated('reason'));

        return response()->json(['data' => $periods->review($month)]);
    }
}
