<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\BalancesQuickEntryRequest;
use App\Http\Requests\Finance\ProgressQuickEntryRequest;
use App\Http\Requests\Finance\QuickEntry\ExistingQuickEntryRequest;
use App\Http\Requests\Finance\QuickEntry\PettyItemsRequest;
use App\Http\Requests\Finance\QuickEntry\QuickEntryUsageRequest;
use App\Http\Requests\Finance\QuickEntry\StoreQuickEntryRequest;
use App\Http\Requests\Finance\SettlementDiscountQuickEntryRequest;
use App\Models\Party;
use App\Queries\Finance\QuickEntryExistingQuery;
use App\Queries\Finance\QuickEntryProgressQuery;
use App\Queries\Finance\QuickEntryUsageQuery;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\QuickEntryService;
use App\Services\Finance\SettlementDiscountService;
use App\Services\Parties\PartyBalanceSummary;
use Illuminate\Http\JsonResponse;

/**
 * The bulk entry table: saving rows and the lookups that help fill it in.
 */
class QuickEntryController extends Controller
{
    public function store(StoreQuickEntryRequest $request, QuickEntryService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->process($request->validated('rows'), $request->user()),
        ]);
    }

    /**
     * What the system already holds for one party (or the day's walk-in sales) on one date,
     * so the page can warn before the same invoice or payment is typed in twice.
     */
    public function existing(ExistingQuickEntryRequest $request, QuickEntryExistingQuery $existing): JsonResponse
    {
        return response()->json(['data' => $existing->for($request->validated(), $request->user())]);
    }

    /**
     * The item names already used on petty expenses (فطور، ضيافة…), most used first, so a new row can pick one
     * instead of typing it again a little differently.
     */
    public function pettyItems(PettyItemsRequest $request, QuickEntryService $service): JsonResponse
    {
        return response()->json(['data' => $service->pettyItemNames()]);
    }

    /**
     * How often each party and product has been used, so the pickers can list the most used first:
     * typing "محمد" then shows the Mohammad you deal with most before the others.
     */
    public function usage(QuickEntryUsageRequest $request, QuickEntryUsageQuery $usage): JsonResponse
    {
        $counts = $usage->counts();

        return response()->json(['data' => [
            'parties' => (object) $counts['parties'],
            'products' => (object) $counts['products'],
        ]]);
    }

    /**
     * Saved balances of the parties shown in the table, so each row can say how much
     * the party owes us or we owe it before and after the rows still waiting to be saved.
     */
    public function balances(BalancesQuickEntryRequest $request, PartyBalanceSummary $summary): JsonResponse
    {
        $user = $request->user();
        $parties = Party::query()->whereIn('id', array_map('intval', $request->validated('ids')))->get(['id']);
        $balances = $summary->forParties(
            $parties,
            FinanceAuthorization::allows($user, 'finance.sales.view'),
            FinanceAuthorization::allows($user, 'finance.purchases.view'),
            FinanceAuthorization::allows($user, 'finance.cash.view'),
        );

        return response()->json([
            'data' => $parties->mapWithKeys(fn (Party $party): array => [
                $party->id => [
                    'owed_to_us' => round((float) ($balances[$party->id]['owed_to_us'] ?? 0), 4),
                    'we_owe' => round((float) ($balances[$party->id]['we_owe'] ?? 0), 4),
                ],
            ]),
        ]);
    }

    /**
     * Where the user stopped entering paper records: for each entry type the last
     * date and reference, and how many records exist on each day.
     */
    public function progress(ProgressQuickEntryRequest $request, QuickEntryProgressQuery $progress): JsonResponse
    {
        return response()->json(['data' => $progress->since(
            $request->validated('from'),
            FinanceAuthorization::allows($request->user(), 'finance.cash.view'),
        )]);
    }

    /**
     * A discount typed by hand on what is left after a payment (see SettlementDiscountService).
     */
    public function settlementDiscount(SettlementDiscountQuickEntryRequest $request, SettlementDiscountService $service): JsonResponse
    {
        $data = $request->validated();

        $party = Party::query()->findOrFail((int) $data['party_id']);
        abort_unless($request->user()?->can('view', $party), 403);

        $applied = $service->apply($party, $data['side'] === 'customer', $data['date'], (float) $data['amount'], $data['notes'] ?? null, $request->user());

        return response()->json(['data' => ['discount' => number_format($applied, 4, '.', '')]], 201);
    }
}
