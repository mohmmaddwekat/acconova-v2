<?php

namespace App\Actions\Billing;

use App\Models\BillingAccount;
use App\Models\BillingManualPayment;
use App\Models\Organization;
use App\Models\PlatformPromotionRedemption;
use App\Models\User;
use App\Queries\Billing\PendingManualPaymentQuery;
use App\Services\Platform\PromotionService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubmitManualPaymentRequest
{
    public function __construct(
        private PendingManualPaymentQuery $pending,
        private PromotionService $promotions,
    ) {}

    /**
     * Create the workspace's pending offline payment request, or update the one
     * it already has, applying an optional promo code.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: BillingManualPayment, 1: bool} the request and whether it was created
     *
     * @throws ValidationException
     */
    public function execute(Organization $organization, ?User $user, array $data): array
    {
        $planKey = (string) $data['plan_key'];
        $interval = (string) $data['billing_interval'];
        $plan = (array) config('billing.plans.'.$planKey, []);
        $amountMinor = (int) data_get($plan, 'display.'.($interval === 'year' ? 'year' : 'month').'_amount_minor', 0);
        $currency = strtoupper((string) data_get($plan, 'display.currency', 'USD'));

        if ($amountMinor < 1) {
            throw ValidationException::withMessages([
                'plan_key' => 'The selected plan does not have a valid offline payment amount.',
            ]);
        }

        $reference = trim((string) ($data['reference'] ?? '')) ?: null;
        $notes = trim((string) ($data['notes'] ?? '')) ?: null;
        $payment = $this->pending->latestCreated((int) $organization->id);

        if ($reference && $this->pending->referenceIsUsed((int) $organization->id, $reference, $payment?->id)) {
            throw ValidationException::withMessages([
                'reference' => 'This payment reference has already been used for this workspace.',
            ]);
        }

        $quote = filled($data['promo_code'] ?? null)
            ? $this->promotions->quote((string) $data['promo_code'], $organization, $planKey, $interval, $amountMinor, $currency, $payment?->id)
            : null;

        if ($quote) {
            $amountMinor = $quote['total_minor'];
        }

        $attributes = [
            'billing_account_id' => BillingAccount::query()->where('organization_id', $organization->id)->value('id'),
            'requested_by_user_id' => $user?->id,
            'recorded_by_user_id' => null,
            'reviewed_by_user_id' => null,
            'method' => (string) $data['method'],
            'reference' => $reference,
            'status' => 'pending',
            'plan_key' => $planKey,
            'billing_interval' => $interval,
            'period_count' => 1,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'service_period_start' => null,
            'service_period_end' => null,
            'paid_at' => null,
            'confirmed_at' => null,
            'requested_at' => now(),
            'reviewed_at' => null,
            'rejection_reason' => null,
            'notes' => $notes,
        ];

        if ($payment) {
            $payment->forceFill($attributes)->save();
            $created = false;
        } else {
            $payment = BillingManualPayment::query()->create([
                'organization_id' => $organization->id,
                'receipt_number' => 'REQ-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                ...$attributes,
            ]);
            $created = true;
        }

        $this->recordRedemption($organization, $payment, $quote, $currency);

        return [$payment, $created];
    }

    /**
     * @param  array<string, mixed>|null  $quote
     */
    private function recordRedemption(Organization $organization, BillingManualPayment $payment, ?array $quote, string $currency): void
    {
        PlatformPromotionRedemption::query()->where('billing_manual_payment_id', $payment->id)->delete();

        if (! $quote) {
            return;
        }

        PlatformPromotionRedemption::query()
            ->where('platform_promotion_id', $quote['promotion']->id)
            ->where('organization_id', $organization->id)
            ->delete();

        PlatformPromotionRedemption::query()->create([
            'platform_promotion_id' => $quote['promotion']->id,
            'organization_id' => $organization->id,
            'billing_manual_payment_id' => $payment->id,
            'discount_minor' => $quote['discount_minor'],
            'currency' => $currency,
        ]);
    }
}
