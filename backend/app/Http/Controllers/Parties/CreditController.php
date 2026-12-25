<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\AssessCreditRequest;
use App\Http\Requests\Parties\CreditPartyRequest;
use App\Http\Requests\Parties\CreditRequest;
use App\Http\Requests\Parties\DecideCreditRequest;
use App\Http\Requests\Parties\ReviewCreditRequest;
use App\Services\Credit\CreditRecommendationService;
use Illuminate\Http\JsonResponse;

/**
 * Credit policy, the explained credit recommendation for a customer, and the merchant's recorded decision.
 * Viewing needs sales and account visibility; the policy and decisions need finance approval rights.
 */
class CreditController extends Controller
{
    private const POLICY_FIELDS = [
        'min_history_invoices', 'min_history_days', 'min_on_time_ratio', 'max_avg_days_late', 'max_overdue_ratio',
        'stop_credit_overdue_days', 'stop_credit_bounced_cheques', 'stop_credit_missed_promises', 'lookback_days',
        'credit_days', 'advance_percent', 'limit_months_of_sales', 'max_credit_limit', 'new_customer_terms',
        'cheque_max_postdated_days', 'cheque_exposure_ratio',
    ];

    public function policy(CreditRequest $request, CreditRecommendationService $service): JsonResponse
    {
        return response()->json(['data' => $service->policy()->only(self::POLICY_FIELDS)]);
    }

    public function updatePolicy(ReviewCreditRequest $request, CreditRecommendationService $service): JsonResponse
    {
        return response()->json(['data' => $service->updatePolicy($request->only(self::POLICY_FIELDS))->only(self::POLICY_FIELDS)]);
    }

    public function assessment(AssessCreditRequest $request, int $party, CreditRecommendationService $service): JsonResponse
    {
        return response()->json(['data' => $service->assess($request->party(), $request->asOf())]);
    }

    public function decide(DecideCreditRequest $request, int $party, CreditRecommendationService $service): JsonResponse
    {
        $decision = $service->decide($request->party(), $request->only(['decision', 'credit_limit', 'credit_days', 'advance_percent', 'notes', 'apply_credit_limit']), $request->user());

        return response()->json(['data' => ['id' => $decision->id, 'decision' => $decision->decision, 'overrides_recommendation' => $decision->overrides_recommendation]], 201);
    }

    public function decisions(CreditPartyRequest $request, int $party, CreditRecommendationService $service): JsonResponse
    {
        return response()->json(['data' => $service->decisions($request->party())]);
    }
}
