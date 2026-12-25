<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\DistributePartnerProfit;
use App\Actions\Finance\SaveFinancePartner;
use App\Actions\Finance\SaveFinancePartnerEntry;
use App\Actions\Finance\VoidFinancePartnerEntry;
use App\Actions\Finance\VoidPartnerDistribution;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Funds\DistributePartnerProfitRequest;
use App\Http\Requests\Finance\Funds\FundsRequest;
use App\Http\Requests\Finance\Funds\IndexPartnersRequest;
use App\Http\Requests\Finance\Funds\PartnerProfitRequest;
use App\Http\Requests\Finance\Funds\SavePartnerEntryRequest;
use App\Http\Requests\Finance\Funds\SavePartnerRequest;
use App\Queries\Finance\FinancePartnerQuery;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\FundsWorkspace;
use App\Services\Reports\IncomeStatementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Business partners: capital and profit movements, and sharing out profit.
 */
class FinancePartnerController extends Controller
{
    public function index(IndexPartnersRequest $request, FinancePartnerQuery $partners, FundsWorkspace $workspace): JsonResponse
    {
        $data = $request->validated();
        $partnerId = isset($data['partner_id']) ? (int) $data['partner_id'] : null;

        return response()->json(['data' => [
            'currency' => $workspace->currency(),
            'partners' => $partners->partnerBalances($data['to']),
            'entries' => $partners->periodEntries($data['from'], $data['to'], $partnerId),
            'from' => $data['from'],
            'to' => $data['to'],
            'prior_count' => $partners->movementsBefore($data['from'], $partnerId),
            'period_totals' => $partners->periodTotals($data['from'], $data['to'], $partnerId),
            'distributions' => $partners->distributionsPage(),
            'can_manage' => FundsWorkspace::canManage($request->user()),
            'can_view_profit' => FinanceAuthorization::allows($request->user(), 'finance.sales.view')
                && FinanceAuthorization::allows($request->user(), 'finance.purchases.view'),
        ]]);
    }

    public function savePartner(SavePartnerRequest $request, SaveFinancePartner $action, ?int $partner = null): JsonResponse
    {
        return response()->json(['data' => ['id' => $action->execute($request->validated(), $partner)]]);
    }

    public function saveEntry(SavePartnerEntryRequest $request, SaveFinancePartnerEntry $action, ?int $entry = null): JsonResponse
    {
        return response()->json(['data' => ['id' => $action->execute($request->user(), $request->validated(), $entry)]]);
    }

    public function voidEntry(FundsRequest $request, VoidFinancePartnerEntry $action, int $entry): JsonResponse
    {
        $action->execute($request->user(), $entry);

        return response()->json(['data' => ['voided' => true]]);
    }

    public function profit(PartnerProfitRequest $request, IncomeStatementService $income): JsonResponse
    {
        $report = $income->forRange(CarbonImmutable::parse($request->validated('from')), CarbonImmutable::parse($request->validated('to')));

        return response()->json(['data' => ['net_profit' => $report['totals']['net_profit'], 'missing_costs' => $report['notes']['lines_without_cost']]]);
    }

    public function distribute(DistributePartnerProfitRequest $request, DistributePartnerProfit $action): JsonResponse
    {
        return response()->json(['data' => ['id' => $action->execute($request->user(), $request->validated())]]);
    }

    public function voidDistribution(FundsRequest $request, VoidPartnerDistribution $action, int $distribution): JsonResponse
    {
        $action->execute($request->user(), $distribution);

        return response()->json(['data' => ['voided' => true]]);
    }
}
