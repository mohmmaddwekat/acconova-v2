<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Finance\AccountOpeningService;
use App\Services\Finance\LedgerAccounts;
use App\Services\Finance\LedgerReportService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GeneralLedgerController extends Controller
{
    use ResolvesReportRange;

    /**
     * Opening balance, movement and closing balance for every account.
     */
    public function trialBalance(Request $request, LedgerReportService $ledger): JsonResponse
    {
        $this->authorizeLedger($request);

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $ledger->trialBalance($from, $to, $this->currency($request))]);
    }

    /**
     * The journal lines behind one account's movement, each pointing back to its document.
     */
    public function entries(Request $request, LedgerReportService $ledger): JsonResponse
    {
        $this->authorizeLedger($request);

        $request->validate(['account' => ['required', 'string', Rule::in(array_keys(LedgerAccounts::ALL))]]);

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        $category = $request->validate(['category' => ['nullable', 'string', 'max:40']])['category'] ?? null;

        return response()->json(['data' => $ledger->accountLines((string) $request->query('account'), $from, $to, $this->currency($request), 500, $category)]);
    }

    /**
     * Whether the ledger's receivables and payables agree with the customer and supplier balances.
     */
    public function reconciliation(Request $request, LedgerReportService $ledger): JsonResponse
    {
        $this->authorizeLedger($request);

        [, $to] = $this->range($request, CarbonImmutable::today()->startOfMonth());

        return response()->json(['data' => $ledger->reconciliation($to)]);
    }

    /**
     * Sales, cost of goods, expenses and net profit from the ledger, next to the existing income statement for the same dates.
     */
    public function incomeStatement(Request $request, LedgerReportService $ledger): JsonResponse
    {
        $this->authorizeLedger($request);

        [$from, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => [
            ...$ledger->incomeStatement($from, $to, $this->currency($request)),
            // The legacy statement combines currencies and incomparable cost and
            // wage sources. Never present it as a comparable total.
            'compare' => null,
        ]]);
    }

    public function balanceSheet(Request $request, LedgerReportService $ledger): JsonResponse
    {
        $this->authorizeLedger($request);

        [, $to] = $this->range($request, CarbonImmutable::today()->startOfYear());

        return response()->json(['data' => $ledger->balanceSheet($to, $this->currency($request))]);
    }

    public function accountOpening(Request $request, AccountOpeningService $openings): JsonResponse
    {
        $this->authorizeLedger($request);

        return response()->json(['data' => [...$openings->current(), 'can_manage' => $this->canManage()]]);
    }

    public function setAccountOpening(Request $request, AccountOpeningService $openings): JsonResponse
    {
        $this->authorizeLedger($request);
        abort_unless($this->canManage(), 403);

        $rules = ['date' => ['required', 'date_format:Y-m-d']];

        foreach (AccountOpeningService::ACCOUNTS as $account) {
            $rules['balances.'.$account] = ['nullable', 'numeric', 'min:0', 'max:999999999999'];
        }

        $data = $request->validate($rules);
        $openings->set($data['date'], $data['balances'] ?? []);

        return response()->json(['data' => [...$openings->current(), 'can_manage' => true]]);
    }

    /** Only an owner or an admin may enter the opening balances. */
    private function canManage(): bool
    {
        return in_array(app(TenantContext::class)->role()->value, ['owner', 'admin'], true);
    }

    private function authorizeLedger(Request $request): void
    {
        $this->authorizeReports($request);
        WorkspaceFeaturePermissions::authorize($request->user(), 'reports.ledger_activity.view');
    }

    private function currency(Request $request): string
    {
        $currency = $request->validate(['currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/']])['currency'] ?? null;

        return $currency ? strtoupper($currency) : strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }
}
