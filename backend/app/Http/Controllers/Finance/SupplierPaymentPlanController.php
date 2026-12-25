<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Supplier\ReviewSupplierPlanRequest;
use App\Http\Requests\Finance\Supplier\SupplierPlanOptionsRequest;
use App\Http\Requests\Finance\Supplier\ViewSupplierPlanRequest;
use App\Http\Resources\SupplierPaymentPlanResource;
use App\Http\Resources\SupplierPaymentPlanSummaryResource;
use App\Models\SupplierPaymentPlan;
use App\Services\Finance\SupplierPaymentPlanService;
use Illuminate\Http\JsonResponse;

/**
 * Proposed supplier payments. Viewing and drafting need cash and purchases
 * visibility; approving a plan and changing the rules need finance approval
 * rights. No endpoint here moves money or records a payment.
 */
class SupplierPaymentPlanController extends Controller
{
    private const POLICY_FIELDS = ['operating_reserve', 'min_partial_percent', 'pay_days_before_due', 'overdue_first', 'party_priorities'];

    public function policy(ViewSupplierPlanRequest $request, SupplierPaymentPlanService $service): JsonResponse
    {
        return response()->json(['data' => $service->policy()->only(self::POLICY_FIELDS)]);
    }

    public function updatePolicy(ReviewSupplierPlanRequest $request, SupplierPaymentPlanService $service): JsonResponse
    {
        return response()->json(['data' => $service->updatePolicy($request->only(self::POLICY_FIELDS))->only(self::POLICY_FIELDS)]);
    }

    public function proposal(SupplierPlanOptionsRequest $request, SupplierPaymentPlanService $service): JsonResponse
    {
        return response()->json(['data' => $service->propose(...$request->options())]);
    }

    public function store(SupplierPlanOptionsRequest $request, SupplierPaymentPlanService $service): JsonResponse
    {
        $plan = $service->generate($request->user(), ...$request->options());

        return response()->json(['data' => (new SupplierPaymentPlanResource($plan))->resolve($request)], 201);
    }

    public function index(ViewSupplierPlanRequest $request): JsonResponse
    {
        return response()->json(['data' => SupplierPaymentPlanSummaryResource::collection(SupplierPaymentPlan::query()->latest('id')->limit(20)->get())->resolve($request)]);
    }

    public function show(ViewSupplierPlanRequest $request, int $plan): JsonResponse
    {
        return response()->json(['data' => (new SupplierPaymentPlanResource(SupplierPaymentPlan::query()->with('items')->findOrFail($plan)))->resolve($request)]);
    }

    public function approve(ReviewSupplierPlanRequest $request, int $plan, SupplierPaymentPlanService $service): JsonResponse
    {
        $approved = $service->approve(SupplierPaymentPlan::query()->findOrFail($plan), $request->user());

        return response()->json(['data' => (new SupplierPaymentPlanResource($approved))->resolve($request)]);
    }

    public function refresh(ViewSupplierPlanRequest $request, int $plan, SupplierPaymentPlanService $service): JsonResponse
    {
        $result = $service->refresh(SupplierPaymentPlan::query()->with('items')->findOrFail($plan), $request->user());

        return response()->json(['data' => (new SupplierPaymentPlanResource($result['plan']))->resolve($request), 'changes' => $result['changes']]);
    }
}
