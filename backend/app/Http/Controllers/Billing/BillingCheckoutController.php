<?php

namespace App\Http\Controllers\Billing;

use App\Actions\Billing\CancelPendingManualPayments;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CheckoutRequest;
use App\Http\Requests\Billing\ManageBillingRequest;
use App\Services\Billing\BillingFlowException;
use App\Services\Billing\CheckoutEligibility;
use App\Services\Billing\StripeBillingGateway;
use App\Services\Billing\StripePaymentMethodPortal;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Throwable;

class BillingCheckoutController extends Controller
{
    public function checkout(
        CheckoutRequest $request,
        CheckoutEligibility $eligibility,
        StripeBillingGateway $billing,
        CancelPendingManualPayments $cancelPending,
    ): JsonResponse {
        $organization = app(TenantContext::class)->organization();

        try {
            $eligibility->assertCanStartCheckout($organization);
        } catch (BillingFlowException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
            ], 409);
        }

        try {
            $url = $billing->checkoutUrl(
                $organization,
                $request->user(),
                (string) $request->validated('plan'),
                (string) $request->validated('interval'),
            );
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Billing is temporarily unavailable. Please try again.',
                'code' => 'BILLING_UNAVAILABLE',
            ], 503);
        }

        $cancelPending->execute((int) $organization->id);

        return response()->json(['data' => ['url' => $url]]);
    }

    public function portal(ManageBillingRequest $request, StripePaymentMethodPortal $paymentMethods): JsonResponse
    {
        try {
            $url = $paymentMethods->url(app(TenantContext::class)->organization());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Payment settings are temporarily unavailable.',
                'code' => 'BILLING_PORTAL_UNAVAILABLE',
            ], 503);
        }

        return response()->json(['data' => ['url' => $url]]);
    }
}
