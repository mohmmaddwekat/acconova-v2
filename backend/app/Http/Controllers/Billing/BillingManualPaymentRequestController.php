<?php

namespace App\Http\Controllers\Billing;

use App\Actions\Billing\CancelManualPaymentRequest;
use App\Actions\Billing\SubmitManualPaymentRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CancelManualPaymentRequest as CancelManualPaymentHttpRequest;
use App\Http\Requests\Billing\PreviewManualPromotionRequest;
use App\Http\Requests\Billing\StoreManualPaymentRequest;
use App\Http\Resources\ManualPaymentResource;
use App\Models\BillingManualPayment;
use App\Queries\Billing\PendingManualPaymentQuery;
use App\Services\Platform\PromotionService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BillingManualPaymentRequestController extends Controller
{
    public function current(Request $request, PendingManualPaymentQuery $pending): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.view');

        $payment = $pending->latestRequested((int) app(TenantContext::class)->organization()->id);

        return response()->json([
            'data' => [
                'request' => $payment ? (new ManualPaymentResource($payment))->resolve($request) : null,
                'methods' => StoreManualPaymentRequest::METHODS,
            ],
        ]);
    }

    public function store(StoreManualPaymentRequest $request, SubmitManualPaymentRequest $action): JsonResponse
    {
        [$payment, $created] = $action->execute(app(TenantContext::class)->organization(), $request->user(), $request->validated());

        return (new ManualPaymentResource($payment->fresh()))
            ->additional([
                'ok' => true,
                'message' => $created
                    ? 'Manual payment request submitted for admin confirmation.'
                    : 'Pending manual payment request updated.',
            ])
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    public function previewPromotion(PreviewManualPromotionRequest $request, PromotionService $promotions): JsonResponse
    {
        $data = $request->validated();
        $plan = (array) config('billing.plans.'.$data['plan_key'], []);
        $amountMinor = (int) data_get($plan, 'display.'.$data['billing_interval'].'_amount_minor', 0);
        $currency = strtoupper((string) data_get($plan, 'display.currency', 'USD'));

        $quote = $promotions->quote($data['promo_code'], app(TenantContext::class)->organization(), $data['plan_key'], $data['billing_interval'], $amountMinor, $currency);

        return response()->json([
            'ok' => true,
            'name' => $quote['promotion']->name,
            'discount_minor' => $quote['discount_minor'],
            'total_minor' => $quote['total_minor'],
            'currency' => $currency,
        ]);
    }

    public function cancel(
        CancelManualPaymentHttpRequest $request,
        BillingManualPayment $payment,
        CancelManualPaymentRequest $action,
    ): JsonResponse {
        $action->execute(app(TenantContext::class)->organization(), $payment);

        return response()->json([
            'ok' => true,
            'message' => 'Manual payment request cancelled.',
        ]);
    }
}
