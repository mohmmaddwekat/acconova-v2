<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingInvoice;
use App\Services\Billing\AiCreditService;
use App\Services\Billing\BillingAddonService;
use App\Services\Billing\BillingFlowException;
use App\Services\Billing\BillingGrowthService;
use App\Services\Billing\BillingPaymentPreference;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Throwable;

final class BillingGrowthController extends Controller
{
    public function show(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeView($request);

        return response()->json([
            'data' => $growth->snapshot(app(TenantContext::class)->organization()),
        ]);
    }

    public function purchaseAddon(Request $request, BillingAddonService $addons): JsonResponse
    {
        $this->authorizeManage($request);
        $keys = array_keys((array) config('billing_growth.addons', []));
        $data = $request->validate([
            'addon' => ['required', 'string', Rule::in($keys)],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'target_quantity' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        try {
            $organization = app(TenantContext::class)->organization();

            if ($addons->usesManualBilling($organization)) {
                $current = (int) ($addons->activeForOrganization((int) $organization->id)[(string) $data['addon']]['quantity'] ?? 0);
                $target = isset($data['target_quantity'])
                    ? (int) $data['target_quantity']
                    : $current + (int) ($data['quantity'] ?? 1);

                return response()->json(['data' => $addons->requestManual(
                    $organization,
                    (string) $data['addon'],
                    $target,
                    $request->user()?->id,
                )]);
            }

            if (! $addons->hasSubscription($organization)) {
                return response()->json([
                    'message' => 'Subscribe to a plan before adding extra seats or storage.',
                    'code' => 'ADDON_REQUIRES_SUBSCRIPTION',
                ], 422);
            }

            $result = isset($data['target_quantity'])
                ? $addons->setQuantity(
                    $organization,
                    (string) $data['addon'],
                    (int) $data['target_quantity'],
                )
                : $addons->purchase(
                    $organization,
                    (string) $data['addon'],
                    (int) ($data['quantity'] ?? 1),
                );

            return response()->json(['data' => $result]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => $exception->getMessage() !== ''
                    ? $exception->getMessage()
                    : 'Could not update the add-on.',
                'code' => 'BILLING_ADDON_PURCHASE_FAILED',
            ], 422);
        }
    }

    public function setPaymentMethod(Request $request, BillingPaymentPreference $preference): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate(['method' => ['required', Rule::in(['card', 'manual'])]]);
        $organization = app(TenantContext::class)->organization();

        try {
            $preference->set($organization, (string) $data['method']);
        } catch (BillingFlowException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
            ], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'The payment method was not changed because the card provider could not be updated.',
                'code' => 'PAYMENT_SWITCH_FAILED',
            ], 422);
        }

        return response()->json(['data' => ['method' => $preference->current($organization)]]);
    }

    public function purchaseAiCredits(Request $request, AiCreditService $credits): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:100', 'max:10000000'],
            'auto_recharge' => ['required', 'boolean'],
            'threshold_tokens' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);

        try {
            $organization = app(TenantContext::class)->organization();

            if (app(BillingAddonService::class)->usesManualBilling($organization)) {
                return response()->json(['data' => $credits->requestManual(
                    $organization,
                    (int) $data['amount_minor'],
                    $request->user()?->id,
                )]);
            }

            return response()->json([
                'data' => $credits->checkout(
                    app(TenantContext::class)->organization(),
                    (int) $data['amount_minor'],
                    (bool) $data['auto_recharge'],
                    (int) $data['threshold_tokens'],
                ),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => $exception->getMessage() !== ''
                    ? $exception->getMessage()
                    : 'Could not start AI credit checkout.',
                'code' => 'AI_CREDIT_CHECKOUT_FAILED',
            ], 422);
        }
    }

    public function extendTrial(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeManage($request);

        return $this->run(fn () => $growth->requestTrialExtension(app(TenantContext::class)->organization()));
    }

    public function cancel(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate([
            'reason' => ['required', 'string', Rule::in(['too_expensive', 'not_using', 'missing_feature', 'temporary', 'other'])],
            'feedback' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->run(fn () => $growth->scheduleCancellation(
            app(TenantContext::class)->organization(),
            (string) $data['reason'],
            isset($data['feedback']) ? (string) $data['feedback'] : null,
        ));
    }

    public function resumeRenewal(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeManage($request);

        return $this->run(fn () => $growth->resumeRenewal(app(TenantContext::class)->organization()));
    }

    public function pause(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate(['days' => ['required', 'integer', Rule::in([30, 60, 90])]]);

        return $this->run(fn () => $growth->pause(app(TenantContext::class)->organization(), (int) $data['days']));
    }

    public function resume(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeManage($request);

        return $this->run(fn () => $growth->resume(app(TenantContext::class)->organization()));
    }

    public function spendCap(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate([
            'amount_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'currency' => ['required', 'string', 'size:3'],
        ]);
        $growth->setSpendCap(
            app(TenantContext::class)->organization(),
            isset($data['amount_minor']) ? (int) $data['amount_minor'] : null,
            (string) $data['currency'],
        );

        return response()->json(['ok' => true]);
    }

    public function referral(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate(['email' => ['nullable', 'email:rfc', 'max:254']]);
        $code = $growth->createReferral(
            app(TenantContext::class)->organization(),
            isset($data['email']) ? (string) $data['email'] : null,
        );

        return response()->json(['data' => ['code' => $code]]);
    }

    public function redeem(Request $request, BillingGrowthService $growth): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:80']]);
        $redeemed = $growth->redeemOfferCode(
            app(TenantContext::class)->organization(),
            (string) $data['code'],
        );

        return response()->json(['data' => ['redeemed' => $redeemed]], $redeemed ? 200 : 422);
    }

    public function invoice(Request $request, BillingInvoice $invoice): Response
    {
        $this->authorizeView($request);
        $organization = app(TenantContext::class)->organization();
        abort_unless((int) $invoice->organization_id === (int) $organization->id, 404);

        $number = e($invoice->number ?: '#'.$invoice->id);
        $status = e($invoice->status ?: '—');
        $currency = e(strtoupper((string) ($invoice->currency ?: 'USD')));
        $issued = e($invoice->issued_at?->format('Y-m-d') ?: '—');
        $due = e($invoice->due_at?->format('Y-m-d') ?: '—');
        $amount = number_format(((int) $invoice->amount_due_minor) / 100, 2);
        $paid = number_format(((int) $invoice->amount_paid_minor) / 100, 2);
        $workspace = e((string) ($organization->name ?? 'Workspace'));
        $nonce = base64_encode(random_bytes(16));

        $help = app()->getLocale() === 'ar'
            ? 'طابق اسم المساحة ورقم الفاتورة والعملة. راجع المبلغ المدفوع وحالة الاشتراك، ثم اختر الطباعة لحفظ نسخة PDF.'
            : 'Check workspace, invoice number and currency. Review the paid amount and status, then use Print to save a PDF copy.';

        return response("<!doctype html><html><head><meta charset=\"utf-8\"><title>AccoNova Invoice {$number}</title><style>body{font-family:Arial,sans-serif;background:#f6f8fb;color:#162235;margin:0;padding:40px}.sheet{max-width:820px;margin:auto;background:#fff;border:1px solid #dfe6ef;border-radius:18px;padding:36px}.top{display:flex;justify-content:space-between;gap:20px;border-bottom:1px solid #e7ecf2;padding-bottom:22px}.brand{font-size:26px;font-weight:800}.muted{color:#6b7a90;font-size:13px}.grid{display:grid;grid-template-columns:repeat(2,1fr);gap:14px;margin:24px 0}.box{border:1px solid #e5eaf0;border-radius:12px;padding:14px}.total{font-size:28px;font-weight:800}.print{margin-top:22px;border:1px solid #1f6fcb;background:transparent;color:#1f6fcb;border-radius:10px;padding:9px 16px;cursor:pointer}summary{cursor:pointer;color:#1f6fcb;margin-bottom:14px}@media print{body{background:#fff;padding:0}.sheet{border:0}.print,details{display:none}}</style></head><body><div class=\"sheet\"><details dir=\"auto\"><summary aria-label=\"Help / مساعدة\">? · Help / مساعدة</summary><p>{$help}</p></details><div class=\"top\"><div><div class=\"brand\">AccoNova</div><div class=\"muted\">Subscription invoice</div></div><div><strong>Invoice {$number}</strong><div class=\"muted\">{$workspace}</div></div></div><div class=\"grid\"><div class=\"box\"><div class=\"muted\">Status</div><strong>{$status}</strong></div><div class=\"box\"><div class=\"muted\">Issued</div><strong>{$issued}</strong></div><div class=\"box\"><div class=\"muted\">Due</div><strong>{$due}</strong></div><div class=\"box\"><div class=\"muted\">Paid</div><strong>{$currency} {$paid}</strong></div></div><div class=\"muted\">Total</div><div class=\"total\">{$currency} {$amount}</div><button class=\"print\" id=\"print-invoice\">Print / Save PDF</button></div><script nonce=\"{$nonce}\">document.getElementById(\"print-invoice\").addEventListener(\"click\",function(){window.print()})</script></body></html>")
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; script-src 'nonce-{$nonce}'; base-uri 'none'; frame-ancestors 'self'");
    }

    private function authorizeView(Request $request): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.view');
    }

    private function authorizeManage(Request $request): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.manage');
    }

    private function run(callable $callback): JsonResponse
    {
        try {
            $callback();

            return response()->json(['ok' => true]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Subscription management is temporarily unavailable.',
                'code' => 'BILLING_GROWTH_ACTION_FAILED',
            ], 503);
        }
    }
}
