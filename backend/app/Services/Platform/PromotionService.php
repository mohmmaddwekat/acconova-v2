<?php

namespace App\Services\Platform;

use App\Models\Organization;
use App\Models\PlatformPromotion;
use Illuminate\Validation\ValidationException;

/**
 * Validates promo codes and works out the discount for one payment.
 */
final class PromotionService
{
    /**
     * @return array{promotion: PlatformPromotion, discount_minor: int, total_minor: int}
     *
     * @throws ValidationException
     */
    public function quote(
        string $code,
        Organization $organization,
        string $planKey,
        string $interval,
        int $amountMinor,
        string $currency,
        ?int $ignorePaymentId = null,
    ): array {
        $promotion = PlatformPromotion::query()
            ->where('code', strtoupper(trim($code)))
            ->first();

        $fail = static fn (string $message) => throw ValidationException::withMessages(['promo_code' => $message]);

        if (! $promotion || ! $promotion->active) {
            $fail('This promo code is not valid.');
        }

        if (($promotion->starts_at && $promotion->starts_at->isFuture())
            || ($promotion->ends_at && $promotion->ends_at->isPast())) {
            $fail('This promo code is not active right now.');
        }

        if (is_array($promotion->plan_keys) && $promotion->plan_keys !== []
            && ! in_array($planKey, $promotion->plan_keys, true)) {
            $fail('This promo code does not apply to the selected plan.');
        }

        if ($promotion->billing_interval && $promotion->billing_interval !== $interval) {
            $fail('This promo code does not apply to the selected billing period.');
        }

        if ($promotion->type === 'fixed' && strtoupper((string) $promotion->currency) !== strtoupper($currency)) {
            $fail('This promo code is in a different currency.');
        }

        $used = $promotion->liveRedemptions()
            ->when($ignorePaymentId, fn ($query) => $query->where('billing_manual_payment_id', '!=', $ignorePaymentId))
            ->count();

        if ($promotion->max_redemptions !== null && $used >= $promotion->max_redemptions) {
            $fail('This promo code has reached its usage limit.');
        }

        $alreadyUsed = $promotion->liveRedemptions()
            ->where('organization_id', $organization->id)
            ->when($ignorePaymentId, fn ($query) => $query->where('billing_manual_payment_id', '!=', $ignorePaymentId))
            ->exists();

        if ($alreadyUsed) {
            $fail('This promo code was already used by your workspace.');
        }

        $discount = $promotion->type === 'percent'
            ? intdiv($amountMinor * min(100, (int) $promotion->value), 100)
            : (int) $promotion->value;

        $discount = max(0, min($discount, $amountMinor - 1));

        return [
            'promotion' => $promotion,
            'discount_minor' => $discount,
            'total_minor' => $amountMinor - $discount,
        ];
    }
}
