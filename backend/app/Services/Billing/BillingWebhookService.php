<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\BillingInvoice;
use App\Models\Organization;
use App\Services\Billing\Webhooks\BillingWebhookPayload;
use App\Services\Marketplace\MarketplaceInstallService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

final class BillingWebhookService
{
    public function __construct(
        private readonly StripeBillingGateway $gateway,
        private readonly AiCreditService $credits,
    ) {}

    /**
     * Verify, deduplicate, and process one provider webhook.
     */
    public function handle(Request $request): void
    {
        $event = $this->verifiedEvent($request);

        $eventId = trim((string) ($event['id'] ?? ''));
        $type = trim((string) ($event['type'] ?? ''));

        if ($eventId === '' || $type === '') {
            throw new InvalidArgumentException(
                'Webhook event metadata is missing.',
            );
        }

        DB::table('billing_webhook_events')->insertOrIgnore([
            'provider_event_id' => $eventId,
            'type' => $type,
            'attempts' => 0,
            'processed_at' => null,
            'last_error' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $object = $event['data']['object'] ?? [];

            if (! is_array($object)) {
                throw new InvalidArgumentException(
                    'Webhook event object is invalid.',
                );
            }

            $subscription = $this->prefetchedSubscription($eventId, $type, $object);

            /*
             * The event row is locked while it is handled, so two deliveries of the same event cannot both run it:
             * the second waits, then sees processed_at and stops. A failure rolls the handler's writes back.
             */
            DB::transaction(function () use ($eventId, $type, $object, $subscription): void {
                $row = DB::table('billing_webhook_events')
                    ->where('provider_event_id', $eventId)
                    ->lockForUpdate()
                    ->first();

                if ($row?->processed_at) {
                    return;
                }

                $this->process($type, $object, $subscription);

                DB::table('billing_webhook_events')
                    ->where('provider_event_id', $eventId)
                    ->update([
                        'attempts' => DB::raw('attempts + 1'),
                        'processed_at' => now(),
                        'last_error' => null,
                        'updated_at' => now(),
                    ]);
            });
        } catch (Throwable $exception) {
            DB::table('billing_webhook_events')
                ->where('provider_event_id', $eventId)
                ->update([
                    'attempts' => DB::raw('attempts + 1'),
                    'last_error' => mb_substr(
                        $exception->getMessage(),
                        0,
                        2000,
                    ),
                    'updated_at' => now(),
                ]);

            throw $exception;
        }
    }

    /**
     * A new card subscription needs its details from Stripe. They are fetched here, before the event row is locked,
     * so a slow Stripe never keeps that lock held. An event that was already handled makes no call.
     *
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>|null
     */
    private function prefetchedSubscription(string $eventId, string $type, array $object): ?array
    {
        if (
            $type !== 'checkout.session.completed'
            || isset($object['metadata']['marketplace_installation_id'])
            || (string) data_get($object, 'metadata.purpose', '') === 'ai_credit_topup'
        ) {
            return null;
        }

        $subscriptionId = app(BillingWebhookPayload::class)->id($object['subscription'] ?? null);

        if (! $subscriptionId) {
            return null;
        }

        $alreadyHandled = DB::table('billing_webhook_events')
            ->where('provider_event_id', $eventId)
            ->whereNotNull('processed_at')
            ->exists();

        return $alreadyHandled ? null : $this->gateway->subscription($subscriptionId);
    }

    /**
     * @return array<string, mixed>
     */
    private function verifiedEvent(
        Request $request,
    ): array {
        $secret = trim((string) config(
            'billing.stripe.webhook_secret',
            '',
        ));

        if ($secret === '') {
            throw new InvalidArgumentException(
                'Webhook signing is not configured.',
            );
        }

        $header = trim((string) $request->header(
            'Stripe-Signature',
            '',
        ));

        $payload = $request->getContent();

        if ($header === '' || $payload === '') {
            throw new InvalidArgumentException(
                'Webhook signature is missing.',
            );
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(
                explode('=', trim($part), 2),
                2,
                null,
            );

            if ($key === 't' && is_numeric($value)) {
                $timestamp = (int) $value;
            }

            if ($key === 'v1' && is_string($value)) {
                $signatures[] = $value;
            }
        }

        if (! $timestamp || $signatures === []) {
            throw new InvalidArgumentException(
                'Webhook signature is invalid.',
            );
        }

        $tolerance = max(
            60,
            (int) config(
                'billing.stripe.webhook_tolerance_seconds',
                300,
            ),
        );

        if (abs(time() - $timestamp) > $tolerance) {
            throw new InvalidArgumentException(
                'Webhook signature has expired.',
            );
        }

        $expected = hash_hmac(
            'sha256',
            $timestamp.'.'.$payload,
            $secret,
        );

        $valid = false;

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $valid = true;
                break;
            }
        }

        if (! $valid) {
            throw new InvalidArgumentException(
                'Webhook signature is invalid.',
            );
        }

        $event = json_decode(
            $payload,
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        if (! is_array($event)) {
            throw new InvalidArgumentException(
                'Webhook payload is invalid.',
            );
        }

        return $event;
    }

    /**
     * @param  array<string, mixed>  $object
     * @param  array<string, mixed>|null  $subscription
     */
    private function process(
        string $type,
        array $object,
        ?array $subscription = null,
    ): void {
        if (isset($object['metadata']['marketplace_installation_id'])) {
            app(MarketplaceInstallService::class)->handleStripeEvent($type, $object);

            return;
        }

        match ($type) {
            'checkout.session.completed' => $this->checkoutCompleted($object, $subscription),

            'payment_intent.succeeded' => $this->credits->completeAutoRecharge($object),

            'customer.subscription.created',
            'customer.subscription.updated',
            'customer.subscription.deleted' => $this->subscriptionChanged($object),

            'invoice.created',
            'invoice.finalized',
            'invoice.paid',
            'invoice.payment_succeeded',
            'invoice.payment_failed',
            'invoice.voided' => $this->invoiceChanged($object),

            'payment_method.attached' => $this->paymentMethodAttached($object),

            'customer.updated' => $this->customerUpdated($object),

            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  array<string, mixed>|null  $subscription
     */
    private function checkoutCompleted(
        array $session,
        ?array $subscription = null,
    ): void {
        if ((string) data_get($session, 'metadata.purpose', '') === 'ai_credit_topup') {
            $this->credits->completeCheckout($session);

            return;
        }

        $organizationId = app(BillingWebhookPayload::class)->positiveInt(
            $session['metadata']['organization_id']
                ?? $session['client_reference_id']
                ?? null,
        );

        if (! $organizationId) {
            return;
        }

        if (! Organization::query()->whereKey($organizationId)->exists()) {
            return;
        }

        $customerId = app(BillingWebhookPayload::class)->id(
            $session['customer'] ?? null,
        );
        $subscriptionId = app(BillingWebhookPayload::class)->id(
            $session['subscription'] ?? null,
        );

        BillingAccount::query()->updateOrCreate(
            [
                'organization_id' => $organizationId,
            ],
            [
                'provider_customer_id' => $customerId,
                'provider_subscription_id' => $subscriptionId,
                'plan_key' => app(BillingWebhookPayload::class)->stringOrNull(
                    $session['metadata']['plan'] ?? null,
                ),
                'billing_interval' => app(BillingWebhookPayload::class)->stringOrNull(
                    $session['metadata']['interval'] ?? null,
                ),
            ],
        );

        if ($subscriptionId) {
            $this->syncSubscription(
                $subscription ?? $this->gateway->subscription($subscriptionId),
                $organizationId,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function subscriptionChanged(
        array $subscription,
    ): void {
        $subscriptionId = app(BillingWebhookPayload::class)->id(
            $subscription['id'] ?? null,
        );

        if (! $subscriptionId) {
            return;
        }

        /*
         * Subscription webhooks already carry the canonical subscription.
         * Avoid a second provider read so cancellation events remain reliable
         * even when the subscription can no longer be retrieved separately.
         */
        $this->syncSubscription(
            $subscription,
            app(BillingWebhookPayload::class)->positiveInt(
                $subscription['metadata']['organization_id']
                    ?? null,
            ),
        );
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function syncSubscription(
        array $subscription,
        ?int $preferredOrganizationId = null,
    ): void {
        $subscriptionId = app(BillingWebhookPayload::class)->id(
            $subscription['id'] ?? null,
        );
        $customerId = app(BillingWebhookPayload::class)->id(
            $subscription['customer'] ?? null,
        );

        $organizationId = $preferredOrganizationId
            ?: app(BillingWebhookPayload::class)->positiveInt(
                $subscription['metadata']['organization_id']
                    ?? null,
            );

        if (! $organizationId) {
            $existing = BillingAccount::query()
                ->when(
                    $subscriptionId,
                    fn ($query) => $query->where(
                        'provider_subscription_id',
                        $subscriptionId,
                    ),
                    fn ($query) => $query->where(
                        'provider_customer_id',
                        $customerId,
                    ),
                )
                ->first();

            $organizationId = $existing
                ? (int) $existing->organization_id
                : null;
        }

        if (
            ! $organizationId
            || ! Organization::query()
                ->whereKey($organizationId)
                ->exists()
        ) {
            return;
        }

        $item = $subscription['items']['data'][0] ?? [];
        $item = is_array($item) ? $item : [];

        $price = $item['price'] ?? [];
        $price = is_array($price) ? $price : [];

        $priceId = app(BillingWebhookPayload::class)->id(
            $price['id'] ?? null,
        );

        $paymentMethod = $subscription['default_payment_method']
            ?? null;

        if (is_string($paymentMethod)) {
            $paymentMethod = $this->gateway->paymentMethod(
                $paymentMethod,
            );
        }

        if (! is_array($paymentMethod)) {
            $paymentMethod = null;
        }

        $card = is_array(
            $paymentMethod['card'] ?? null,
        )
            ? $paymentMethod['card']
            : [];

        $planKey = app(BillingWebhookPayload::class)->stringOrNull(
            $subscription['metadata']['plan'] ?? null,
        ) ?: $this->gateway->planForPrice($priceId);

        BillingAccount::query()->updateOrCreate(
            [
                'organization_id' => $organizationId,
            ],
            [
                'provider_customer_id' => $customerId,
                'provider_subscription_id' => $subscriptionId,
                'plan_key' => $planKey,
                'billing_interval' => app(BillingWebhookPayload::class)->stringOrNull(
                    $price['recurring']['interval'] ?? null,
                ) ?: app(BillingWebhookPayload::class)->stringOrNull(
                    $subscription['metadata']['interval'] ?? null,
                ),
                'status' => app(BillingWebhookPayload::class)->stringOrNull(
                    $subscription['status'] ?? null,
                ),
                'price_id' => $priceId,
                'quantity' => max(
                    1,
                    (int) ($item['quantity'] ?? 1),
                ),
                'amount_minor' => isset($price['unit_amount'])
                    ? max(0, (int) $price['unit_amount'])
                    : null,
                'currency' => isset($price['currency'])
                    ? strtoupper((string) $price['currency'])
                    : null,
                'current_period_start' => app(BillingWebhookPayload::class)->timestamp(
                    $subscription['current_period_start']
                        ?? $item['current_period_start']
                        ?? null,
                ),
                'current_period_end' => app(BillingWebhookPayload::class)->timestamp(
                    $subscription['current_period_end']
                        ?? $item['current_period_end']
                        ?? null,
                ),
                'cancel_at_period_end' => (bool) (
                    $subscription['cancel_at_period_end']
                        ?? false
                ),
                'trial_ends_at' => app(BillingWebhookPayload::class)->timestamp(
                    $subscription['trial_end'] ?? null,
                ),
                'canceled_at' => app(BillingWebhookPayload::class)->timestamp(
                    $subscription['canceled_at'] ?? null,
                ),
                'payment_brand' => app(BillingWebhookPayload::class)->stringOrNull(
                    $card['brand'] ?? null,
                ),
                'payment_last4' => app(BillingWebhookPayload::class)->stringOrNull(
                    $card['last4'] ?? null,
                ),
                'payment_exp_month' => isset($card['exp_month'])
                    ? (int) $card['exp_month']
                    : null,
                'payment_exp_year' => isset($card['exp_year'])
                    ? (int) $card['exp_year']
                    : null,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function invoiceChanged(
        array $invoice,
    ): void {
        $invoiceId = app(BillingWebhookPayload::class)->id(
            $invoice['id'] ?? null,
        );

        if (! $invoiceId) {
            return;
        }

        $customerId = app(BillingWebhookPayload::class)->id(
            $invoice['customer'] ?? null,
        );

        $subscriptionId = app(BillingWebhookPayload::class)->id(
            $invoice['subscription'] ?? null,
        );

        if (! $customerId && ! $subscriptionId) {
            return;
        }

        $account = BillingAccount::query()
            ->where(function ($query) use (
                $customerId,
                $subscriptionId,
            ): void {
                if ($subscriptionId) {
                    $query->where(
                        'provider_subscription_id',
                        $subscriptionId,
                    );
                }

                if ($customerId) {
                    $method = $subscriptionId
                        ? 'orWhere'
                        : 'where';

                    $query->{$method}(
                        'provider_customer_id',
                        $customerId,
                    );
                }
            })
            ->first();

        if (! $account) {
            return;
        }

        BillingInvoice::query()->updateOrCreate(
            [
                'provider_invoice_id' => $invoiceId,
            ],
            [
                'organization_id' => $account->organization_id,
                'number' => app(BillingWebhookPayload::class)->stringOrNull(
                    $invoice['number'] ?? null,
                ),
                'status' => app(BillingWebhookPayload::class)->stringOrNull(
                    $invoice['status'] ?? null,
                ),
                'amount_due_minor' => max(
                    0,
                    (int) ($invoice['amount_due'] ?? 0),
                ),
                'amount_paid_minor' => max(
                    0,
                    (int) ($invoice['amount_paid'] ?? 0),
                ),
                'currency' => isset($invoice['currency'])
                    ? strtoupper((string) $invoice['currency'])
                    : null,
                'hosted_invoice_url' => app(BillingWebhookPayload::class)->stringOrNull(
                    $invoice['hosted_invoice_url'] ?? null,
                ),
                'invoice_pdf_url' => app(BillingWebhookPayload::class)->stringOrNull(
                    $invoice['invoice_pdf'] ?? null,
                ),
                'issued_at' => app(BillingWebhookPayload::class)->timestamp(
                    $invoice['created'] ?? null,
                ),
                'due_at' => app(BillingWebhookPayload::class)->timestamp(
                    $invoice['due_date'] ?? null,
                ),
                'paid_at' => app(BillingWebhookPayload::class)->timestamp(
                    $invoice['status_transitions']['paid_at']
                        ?? null,
                ),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $method
     */
    private function paymentMethodAttached(
        array $method,
    ): void {
        $customerId = app(BillingWebhookPayload::class)->id(
            $method['customer'] ?? null,
        );

        if (! $customerId) {
            return;
        }

        $card = is_array($method['card'] ?? null)
            ? $method['card']
            : [];

        BillingAccount::query()
            ->where('provider_customer_id', $customerId)
            ->update([
                'payment_brand' => app(BillingWebhookPayload::class)->stringOrNull(
                    $card['brand'] ?? null,
                ),
                'payment_last4' => app(BillingWebhookPayload::class)->stringOrNull(
                    $card['last4'] ?? null,
                ),
                'payment_exp_month' => isset($card['exp_month'])
                    ? (int) $card['exp_month']
                    : null,
                'payment_exp_year' => isset($card['exp_year'])
                    ? (int) $card['exp_year']
                    : null,
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    private function customerUpdated(
        array $customer,
    ): void {
        $customerId = app(BillingWebhookPayload::class)->id(
            $customer['id'] ?? null,
        );

        if (! $customerId) {
            return;
        }

        $paymentMethodId = app(BillingWebhookPayload::class)->id(
            $customer['invoice_settings']['default_payment_method']
                ?? null,
        );

        if (! $paymentMethodId) {
            return;
        }

        $method = $this->gateway->paymentMethod(
            $paymentMethodId,
        );

        if ($method) {
            $method['customer'] = $customerId;
            $this->paymentMethodAttached($method);
        }
    }
}
