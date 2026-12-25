<?php

namespace App\Http\Controllers\Billing;

use App\Actions\Billing\PurchaseBillingAddon;
use App\Actions\Billing\StartAiCreditPurchase;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CancelSubscriptionRequest;
use App\Http\Requests\Billing\CreateReferralRequest;
use App\Http\Requests\Billing\ManageBillingRequest;
use App\Http\Requests\Billing\PauseSubscriptionRequest;
use App\Http\Requests\Billing\PurchaseAddonRequest;
use App\Http\Requests\Billing\PurchaseAiCreditsRequest;
use App\Http\Requests\Billing\RedeemOfferRequest;
use App\Http\Requests\Billing\SetPaymentMethodRequest;
use App\Http\Requests\Billing\SetSpendCapRequest;
use App\Http\Requests\Billing\ViewBillingRequest;
use App\Models\BillingInvoice;
use App\Services\Billing\BillingActionResponder;
use App\Services\Billing\BillingGrowthService;
use App\Services\Billing\BillingPaymentPreference;
use App\Services\Billing\InvoiceHtmlResponse;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Subscription growth tools: add-ons, AI credits, trial, pause, cancel, spend cap and referrals.
 */
final class BillingGrowthController extends Controller
{
    public function __construct(
        private TenantContext $tenant,
        private BillingActionResponder $responder,
    ) {}

    public function show(ViewBillingRequest $request, BillingGrowthService $growth): JsonResponse
    {
        return response()->json(['data' => $growth->snapshot($this->tenant->organization())]);
    }

    public function purchaseAddon(PurchaseAddonRequest $request, PurchaseBillingAddon $action): JsonResponse
    {
        return $this->responder->respond(
            fn () => ['data' => $action->execute($this->tenant->organization(), $request->user(), $request->validated())],
            'BILLING_ADDON_PURCHASE_FAILED',
            'Could not update the add-on.',
        );
    }

    public function setPaymentMethod(SetPaymentMethodRequest $request, BillingPaymentPreference $preference): JsonResponse
    {
        $organization = $this->tenant->organization();

        return $this->responder->respond(
            function () use ($request, $preference, $organization): array {
                $preference->set($organization, (string) $request->validated('method'));

                return ['data' => ['method' => $preference->current($organization)]];
            },
            'PAYMENT_SWITCH_FAILED',
            'The payment method was not changed because the card provider could not be updated.',
            showMessage: false,
        );
    }

    public function purchaseAiCredits(PurchaseAiCreditsRequest $request, StartAiCreditPurchase $action): JsonResponse
    {
        return $this->responder->respond(
            fn () => ['data' => $action->execute($this->tenant->organization(), $request->user(), $request->validated())],
            'AI_CREDIT_CHECKOUT_FAILED',
            'Could not start AI credit checkout.',
            refusals: false,
        );
    }

    public function extendTrial(ManageBillingRequest $request, BillingGrowthService $growth): JsonResponse
    {
        return $this->subscriptionChange(fn () => $growth->requestTrialExtension($this->tenant->organization()));
    }

    public function cancel(CancelSubscriptionRequest $request, BillingGrowthService $growth): JsonResponse
    {
        $data = $request->validated();

        return $this->subscriptionChange(fn () => $growth->scheduleCancellation(
            $this->tenant->organization(),
            (string) $data['reason'],
            isset($data['feedback']) ? (string) $data['feedback'] : null,
        ));
    }

    public function resumeRenewal(ManageBillingRequest $request, BillingGrowthService $growth): JsonResponse
    {
        return $this->subscriptionChange(fn () => $growth->resumeRenewal($this->tenant->organization()));
    }

    public function pause(PauseSubscriptionRequest $request, BillingGrowthService $growth): JsonResponse
    {
        return $this->subscriptionChange(fn () => $growth->pause($this->tenant->organization(), (int) $request->validated('days')));
    }

    public function resume(ManageBillingRequest $request, BillingGrowthService $growth): JsonResponse
    {
        return $this->subscriptionChange(fn () => $growth->resume($this->tenant->organization()));
    }

    public function spendCap(SetSpendCapRequest $request, BillingGrowthService $growth): JsonResponse
    {
        $data = $request->validated();
        $growth->setSpendCap(
            $this->tenant->organization(),
            isset($data['amount_minor']) ? (int) $data['amount_minor'] : null,
            (string) $data['currency'],
        );

        return response()->json(['ok' => true]);
    }

    public function referral(CreateReferralRequest $request, BillingGrowthService $growth): JsonResponse
    {
        $email = $request->validated('email');
        $code = $growth->createReferral($this->tenant->organization(), $email !== null ? (string) $email : null);

        return response()->json(['data' => ['code' => $code]]);
    }

    public function redeem(RedeemOfferRequest $request, BillingGrowthService $growth): JsonResponse
    {
        $redeemed = $growth->redeemOfferCode($this->tenant->organization(), (string) $request->validated('code'));

        return response()->json(['data' => ['redeemed' => $redeemed]], $redeemed ? 200 : 422);
    }

    public function invoice(ViewBillingRequest $request, BillingInvoice $invoice, InvoiceHtmlResponse $page): Response
    {
        return $page->make($invoice, $this->tenant->organization());
    }

    /**
     * Run a subscription change; any failure is reported as the service being temporarily unavailable.
     */
    private function subscriptionChange(callable $change): JsonResponse
    {
        return $this->responder->respond(
            function () use ($change): array {
                $change();

                return ['ok' => true];
            },
            'BILLING_GROWTH_ACTION_FAILED',
            'Subscription management is temporarily unavailable.',
            showMessage: false,
            refusals: false,
            status: 503,
        );
    }
}
