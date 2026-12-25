<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\LedgerActivityEntriesRequest;
use App\Http\Requests\Reports\LedgerActivityPageRequest;
use App\Http\Requests\Reports\LedgerActivityRequest;
use App\Services\Finance\LedgerReportService;
use App\Services\Reports\LedgerActivityReportService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class LedgerActivityReportController extends Controller
{
    public function page(LedgerActivityPageRequest $request, string $kind): Response
    {
        return Inertia::render('Reports/LedgerActivity', ['kind' => $kind]);
    }

    public function index(LedgerActivityRequest $request, string $kind, LedgerActivityReportService $activity): JsonResponse
    {
        $account = $request->validated('account') ?? '1000';
        [$from, $to] = $request->range(CarbonImmutable::today()->startOfYear());
        $start = $from->toDateString();
        $end = $to->toDateString();
        $organization = (int) app(TenantContext::class)->id();

        return response()->json(['data' => [
            'from' => $start, 'to' => $end, 'account' => $account,
            'currencies' => $kind === 'equity' ? $activity->equity($organization, $start, $end) : $activity->daily($organization, $account, $start, $end),
        ]]);
    }

    public function entries(LedgerActivityEntriesRequest $request, LedgerReportService $ledger): JsonResponse
    {
        $data = $request->validated();
        $day = CarbonImmutable::parse($data['day']);
        $lines = $ledger->accountLines($data['account'], $day, $day, strtoupper($data['currency']), 501);

        return response()->json(['data' => ['lines' => array_slice($lines, 0, 500), 'truncated' => count($lines) > 500]]);
    }
}
