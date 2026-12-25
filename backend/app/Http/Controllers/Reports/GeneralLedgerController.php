<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\LedgerEntriesRequest;
use App\Http\Requests\Reports\LedgerPageRequest;
use App\Http\Requests\Reports\LedgerRangeRequest;
use App\Http\Requests\Reports\SetAccountOpeningRequest;
use App\Services\Finance\AccountOpeningService;
use App\Services\Finance\LedgerReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class GeneralLedgerController extends Controller
{
    /**
     * Opening balance, movement and closing balance for every account.
     */
    public function trialBalance(LedgerRangeRequest $request, LedgerReportService $ledger): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $ledger->trialBalance($from, $to, $request->currency())]);
    }

    /**
     * The journal lines behind one account's movement, each pointing back to its document.
     */
    public function entries(LedgerEntriesRequest $request, LedgerReportService $ledger): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $ledger->accountLines((string) $request->validated('account'), $from, $to, $request->currency(), 500, $request->validated('category'))]);
    }

    /**
     * Whether the ledger's receivables and payables agree with the customer and supplier balances.
     */
    public function reconciliation(LedgerRangeRequest $request, LedgerReportService $ledger): JsonResponse
    {
        [, $to] = $request->range(CarbonImmutable::today()->startOfMonth());

        return response()->json(['data' => $ledger->reconciliation($to)]);
    }

    /**
     * Sales, cost of goods, expenses and net profit from the ledger, next to the existing income statement for the same dates.
     */
    public function incomeStatement(LedgerRangeRequest $request, LedgerReportService $ledger): JsonResponse
    {
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => [
            ...$ledger->incomeStatement($from, $to, $request->currency()),
            // The legacy statement combines currencies and incomparable cost and
            // wage sources. Never present it as a comparable total.
            'compare' => null,
        ]]);
    }

    public function balanceSheet(LedgerRangeRequest $request, LedgerReportService $ledger): JsonResponse
    {
        [, $to] = $request->range(CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $ledger->balanceSheet($to, $request->currency())]);
    }

    public function accountOpening(LedgerPageRequest $request, AccountOpeningService $openings): JsonResponse
    {
        return response()->json(['data' => [...$openings->current(), 'can_manage' => SetAccountOpeningRequest::canManage()]]);
    }

    public function setAccountOpening(SetAccountOpeningRequest $request, AccountOpeningService $openings): JsonResponse
    {
        $data = $request->validated();
        $openings->set($data['date'], $data['balances'] ?? []);

        return response()->json(['data' => [...$openings->current(), 'can_manage' => true]]);
    }
}
