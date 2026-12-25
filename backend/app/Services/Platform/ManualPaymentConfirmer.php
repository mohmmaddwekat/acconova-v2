<?php

namespace App\Services\Platform;

use App\Models\BillingAccount;
use App\Models\BillingManualPayment;
use App\Models\User;
use App\Services\Billing\AiCreditService;
use App\Services\Billing\BillingAddonService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a manual payment into subscription access: extends the plan period, or applies an add-on,
 * then lifts any billing restriction on the organization.
 */
class ManualPaymentConfirmer
{
    private const RELATIONS = ['organization:id,name', 'recordedBy:id,name,email', 'requestedBy:id,name,email', 'reviewedBy:id,name,email'];

    public function confirm(BillingManualPayment $payment, ?User $admin, CarbonImmutable $paidAt): BillingManualPayment
    {
        return $payment->addon_key
            ? $this->confirmAddon($payment, $admin, $paidAt)
            : $this->confirmPlan($payment, $admin, $paidAt);
    }

    /**
     * @throws ValidationException when the same reference was already recorded for the organization
     */
    public function assertReferenceAvailable(int $organizationId, ?string $reference, ?int $ignorePaymentId = null): void
    {
        if (! $reference) {
            return;
        }

        $query = BillingManualPayment::query()->where('organization_id', $organizationId)->where('reference', $reference);

        if ($ignorePaymentId) {
            $query->whereKeyNot($ignorePaymentId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages(['reference' => 'This payment reference has already been recorded for the organization.']);
        }
    }

    /**
     * Loads a pending payment under lock; a reviewed one cannot be decided again.
     *
     * @throws ValidationException
     */
    public function lockPending(BillingManualPayment $payment): BillingManualPayment
    {
        $locked = BillingManualPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== 'pending') {
            throw ValidationException::withMessages(['payment' => 'This manual payment request has already been reviewed.']);
        }

        return $locked;
    }

    public function withRelations(BillingManualPayment $payment): BillingManualPayment
    {
        return $payment->load(self::RELATIONS);
    }

    private function confirmPlan(BillingManualPayment $payment, ?User $admin, CarbonImmutable $paidAt): BillingManualPayment
    {
        $organizationId = (int) $payment->organization_id;
        $interval = (string) $payment->billing_interval;
        $periodCount = max(1, (int) $payment->period_count);
        $amountMinor = max(1, (int) $payment->amount_minor);

        $account = BillingAccount::query()->where('organization_id', $organizationId)->lockForUpdate()->first();

        if ($account?->provider_subscription_id && in_array($account->status, ['active', 'trialing', 'past_due', 'unpaid'], true)) {
            throw ValidationException::withMessages([
                'organization_id' => 'This organization still has a Stripe subscription. Finish or cancel that provider subscription before confirming manual billing.',
            ]);
        }

        $serviceStart = $paidAt;

        if ($account?->current_period_end && $account->current_period_end->isAfter($paidAt)) {
            $serviceStart = CarbonImmutable::instance($account->current_period_end);
        }

        $serviceEnd = $interval === 'year' ? $serviceStart->addYears($periodCount) : $serviceStart->addMonthsNoOverflow($periodCount);

        $accountPeriodStart = $serviceStart;

        if ($account?->billing_source === 'manual' && $account->current_period_start && $account->current_period_end && $account->current_period_end->isAfter($paidAt)) {
            $accountPeriodStart = CarbonImmutable::instance($account->current_period_start);
        }

        $account ??= new BillingAccount(['organization_id' => $organizationId]);

        $account->forceFill([
            'billing_source' => 'manual',
            'provider_subscription_id' => null,
            'plan_key' => (string) $payment->plan_key,
            'billing_interval' => $interval,
            'status' => 'active',
            'price_id' => null,
            'quantity' => 1,
            'amount_minor' => (int) round($amountMinor / $periodCount),
            'currency' => (string) $payment->currency,
            'current_period_start' => $accountPeriodStart,
            'current_period_end' => $serviceEnd,
            'cancel_at_period_end' => false,
            'trial_ends_at' => null,
            'canceled_at' => null,
            'last_manual_payment_at' => $paidAt,
            'payment_brand' => null,
            'payment_last4' => null,
            'payment_exp_month' => null,
            'payment_exp_year' => null,
        ])->save();

        $this->markConfirmed($payment, $account, $admin, $serviceStart, $serviceEnd, $paidAt)->save();

        $this->recoverBillingGrowth($organizationId, $payment, $serviceEnd);

        return $this->withRelations($payment);
    }

    /**
     * An approved add-on payment (extra seats, storage, AI credits, plan upgrade) changes the add-on only; the plan period is untouched.
     */
    private function confirmAddon(BillingManualPayment $payment, ?User $admin, CarbonImmutable $paidAt): BillingManualPayment
    {
        $account = BillingAccount::query()->where('organization_id', $payment->organization_id)->first();

        if ($payment->addon_key === 'plan_upgrade') {
            $plan = (array) config('billing.plans.'.$payment->plan_key.'.display', []);

            $account?->forceFill([
                'plan_key' => (string) $payment->plan_key,
                'amount_minor' => (int) ($plan[$payment->billing_interval === 'year' ? 'year_amount_minor' : 'month_amount_minor'] ?? $account->amount_minor),
            ])->save();
        } elseif ($payment->addon_key === 'ai_credits') {
            app(AiCreditService::class)->applyManual($payment);
        } else {
            app(BillingAddonService::class)->applyManual($payment);
        }

        $this->markConfirmed($payment, $account, $admin, $account?->current_period_start ?? $paidAt, $account?->current_period_end ?? $paidAt, $paidAt)->save();

        return $this->withRelations($payment);
    }

    private function markConfirmed(BillingManualPayment $payment, ?BillingAccount $account, ?User $admin, mixed $start, mixed $end, CarbonImmutable $paidAt): BillingManualPayment
    {
        return $payment->forceFill([
            'billing_account_id' => $account?->id,
            'recorded_by_user_id' => $admin?->id,
            'reviewed_by_user_id' => $admin?->id,
            'status' => 'confirmed',
            'service_period_start' => $start,
            'service_period_end' => $end,
            'paid_at' => $paidAt,
            'confirmed_at' => now(),
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ]);
    }

    private function recoverBillingGrowth(int $organizationId, BillingManualPayment $payment, CarbonImmutable $serviceEnd): void
    {
        DB::table('billing_growth_profiles')->where('organization_id', $organizationId)->update([
            'read_only' => false,
            'grace_ends_at' => null,
            'paused_until' => null,
            'last_payment_recovered_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('billing_growth_events')->insertOrIgnore([
            'organization_id' => $organizationId,
            'type' => 'manual_payment_confirmed',
            'title' => 'Manual subscription payment confirmed',
            'meta' => json_encode([
                'payment_id' => $payment->id,
                'receipt_number' => $payment->receipt_number,
                'method' => $payment->method,
                'amount_minor' => $payment->amount_minor,
                'currency' => $payment->currency,
                'plan_key' => $payment->plan_key,
                'service_period_end' => $serviceEnd->toIso8601String(),
            ], JSON_THROW_ON_ERROR),
            'fingerprint' => 'manual-payment:'.$payment->id,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
