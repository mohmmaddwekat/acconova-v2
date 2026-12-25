<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\CreatePaymentPlan;
use App\Actions\Finance\RecordPlanPayment;
use App\Actions\Finance\TogglePaymentPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\PaymentPlan\IndexPaymentPlansRequest;
use App\Http\Requests\Finance\PaymentPlan\PaymentHistoryRequest;
use App\Http\Requests\Finance\PaymentPlan\ViewPaymentPlansRequest;
use App\Http\Requests\Finance\TogglePaymentPlanRequest;
use App\Http\Requests\RecordPaymentRequest;
use App\Http\Requests\StorePaymentPlanRequest;
use App\Http\Resources\PaymentPlanResource;
use App\Http\Resources\PaymentRecordResource;
use App\Queries\Finance\PaymentPlanQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Recurring payments and receipts the workspace expects, and the payments recorded against them.
 */
class PaymentPlanController extends Controller
{
    public function index(IndexPaymentPlansRequest $request, PaymentPlanQuery $plans): AnonymousResourceCollection
    {
        return PaymentPlanResource::collection($plans->page($request->validated()));
    }

    public function store(StorePaymentPlanRequest $request, CreatePaymentPlan $action): JsonResponse
    {
        return (new PaymentPlanResource($action->execute($request->validated())))->response()->setStatusCode(201);
    }

    public function toggle(TogglePaymentPlanRequest $request, string $plan, TogglePaymentPlan $action): PaymentPlanResource
    {
        return new PaymentPlanResource($action->execute($plan, $request->validated()));
    }

    public function record(RecordPaymentRequest $request, string $plan, RecordPlanPayment $action): JsonResponse
    {
        $record = $action->execute($request->user(), $plan, $request->validated());

        return (new PaymentRecordResource($record))->response()->setStatusCode(201);
    }

    public function history(PaymentHistoryRequest $request, PaymentPlanQuery $plans): AnonymousResourceCollection
    {
        return PaymentRecordResource::collection($plans->historyPage($request->validated('per_page') ?? 25));
    }

    public function reminders(ViewPaymentPlansRequest $request, PaymentPlanQuery $plans): JsonResponse
    {
        return response()->json(['count' => $plans->dueForReminder()->count(), 'url' => route('app.payments.recurring')]);
    }
}
