<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Finance\LedgerReportService;
use App\Services\Reports\LedgerActivityReportService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class LedgerActivityReportController extends Controller
{
    use ResolvesReportRange;

    public function page(Request $request, string $kind): Response
    {
        $this->authorizeActivity($request);

        return Inertia::render('Reports/LedgerActivity', ['kind' => $kind]);
    }

    public function index(Request $request, string $kind, LedgerActivityReportService $activity): JsonResponse
    {
        $this->authorizeActivity($request);
        $data = $request->validate(['account' => ['nullable', Rule::in($activity->accounts())]]);
        $account = $data['account'] ?? '1000';
        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());
        $start = $from->toDateString();
        $end = $to->toDateString();
        $organization = (int) app(TenantContext::class)->id();

        return response()->json(['data' => [
            'from' => $start, 'to' => $end, 'account' => $account,
            'currencies' => $kind === 'equity' ? $activity->equity($organization, $start, $end) : $activity->daily($organization, $account, $start, $end),
        ]]);
    }

    public function entries(Request $request, LedgerActivityReportService $activity, LedgerReportService $ledger): JsonResponse
    {
        $this->authorizeActivity($request);
        $data = $request->validate([
            'account' => ['required', Rule::in($activity->accounts())],
            'currency' => ['required', 'string', 'size:3'],
            'day' => ['required', 'date_format:Y-m-d'],
        ]);
        $day = CarbonImmutable::parse($data['day']);
        $lines = $ledger->accountLines($data['account'], $day, $day, strtoupper($data['currency']), 501);

        return response()->json(['data' => ['lines' => array_slice($lines, 0, 500), 'truncated' => count($lines) > 500]]);
    }

    private function authorizeActivity(Request $request): void
    {
        foreach (['reports.view', 'reports.ledger_activity.view', 'finance.cash.view', 'finance.sales.view', 'finance.purchases.view'] as $permission) {
            abort_unless(WorkspaceFeaturePermissions::allows($request->user(), $permission), 403);
        }
    }
}
