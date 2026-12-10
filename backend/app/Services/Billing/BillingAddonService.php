<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\BillingManualPayment;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class BillingAddonService
{
    public function __construct(
        private readonly StripeSubscriptionManager $subscriptions,
        private readonly StripeBillingGateway $gateway,
    ) {}

    /** @return array<string, mixed> */
    public function purchase(
        Organization $organization,
        string $addonKey,
        int $quantity = 1,
    ): array {
        $account = $this->account($organization);
        $result = $this->subscriptions->purchaseAddon(
            $account,
            $addonKey,
            $quantity,
        );

        $this->persistResult((int) $organization->id, $addonKey, $result);

        return $result;
    }

    /**
     * Set an add-on to the exact requested quantity. This supports upgrade,
     * downgrade and removal (quantity zero) on the same Stripe subscription.
     *
     * @return array<string, mixed>
     */
    public function setQuantity(
        Organization $organization,
        string $addonKey,
        int $targetQuantity,
    ): array {
        $account = $this->account($organization);
        $result = $this->subscriptions->setAddonQuantity(
            $account,
            $addonKey,
            max(0, $targetQuantity),
        );

        $this->persistResult((int) $organization->id, $addonKey, $result);

        return $result;
    }

    /** A card subscription or a manual (prepaid) plan exists, so add-ons can be attached to it. */
    public function hasSubscription(Organization $organization): bool
    {
        $account = BillingAccount::query()->where('organization_id', $organization->id)->first();

        return $account !== null
            && (filled($account->provider_subscription_id) || $account->billing_source === 'manual');
    }

    /** True when the workspace pays by manual transfer (no card subscription), so add-ons go through an admin-approved request. */
    public function usesManualBilling(Organization $organization): bool
    {
        $account = BillingAccount::query()->where('organization_id', $organization->id)->first();
        $preference = app(BillingPaymentPreference::class);

        if ($preference->hasLiveStripeSubscription($account)) {
            return false;
        }

        if ($preference->hasLiveManualPeriod($account)) {
            return true;
        }

        return $preference->current($organization) === BillingPaymentPreference::MANUAL;
    }

    /**
     * Manual billing: raising the quantity opens a pending payment request for the extra units (the quantity
     * only changes once an admin approves it); lowering or removing it takes effect straight away.
     *
     * @return array<string, mixed>
     */
    public function requestManual(
        Organization $organization,
        string $addonKey,
        int $targetQuantity,
        ?int $userId = null,
    ): array {
        $account = BillingAccount::query()->where('organization_id', $organization->id)->firstOrFail();
        $addon = (array) config('billing_growth.addons.'.$addonKey, []);
        $interval = $account->billing_interval === 'year' ? 'year' : 'month';
        $unit = max(0, (int) data_get($addon, 'prices.'.$interval.'.amount_minor', 0));
        $currency = strtoupper((string) ($addon['currency'] ?? 'USD'));
        $target = max(0, $targetQuantity);

        if ($target > (int) ($addon['max_quantity'] ?? 10000)) {
            throw new RuntimeException('The requested quantity is above the allowed maximum.');
        }

        $current = (int) DB::table('billing_growth_addons')
            ->where('organization_id', $organization->id)
            ->where('addon_key', $addonKey)
            ->where('status', 'active')
            ->value('quantity');

        BillingManualPayment::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'pending')
            ->where('addon_key', $addonKey)
            ->delete();

        if ($target <= $current) {
            $this->persistAddon((int) $organization->id, $addonKey, $target, null, null, $interval, $unit, $currency);

            return ['pending' => false, 'manual' => true, 'payment_url' => null, 'quantity' => $target];
        }

        if ($unit < 1) {
            throw new RuntimeException('This add-on has no manual payment price.');
        }

        $amount = ($target - $current) * $unit;

        $payment = BillingManualPayment::query()->create([
            'organization_id' => $organization->id,
            'billing_account_id' => $account->id,
            'requested_by_user_id' => $userId,
            'receipt_number' => 'REQ-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
            'method' => 'bank_transfer',
            'status' => 'pending',
            'plan_key' => (string) $account->plan_key,
            'billing_interval' => $interval,
            'addon_key' => $addonKey,
            'addon_quantity' => $target,
            'period_count' => 1,
            'amount_minor' => $amount,
            'currency' => $currency,
            'requested_at' => now(),
        ]);

        return [
            'pending' => true,
            'manual' => true,
            'payment_url' => null,
            'payment_id' => $payment->id,
            'amount_minor' => $amount,
            'currency' => $currency,
            'quantity' => $current,
            'requested_quantity' => $target,
        ];
    }

    /** Apply an approved manual add-on payment: the add-on now has the requested quantity. */
    public function applyManual(BillingManualPayment $payment): void
    {
        $unit = (int) data_get(
            config('billing_growth.addons.'.$payment->addon_key, []),
            'prices.'.$payment->billing_interval.'.amount_minor',
            0,
        );

        $this->persistAddon(
            (int) $payment->organization_id,
            (string) $payment->addon_key,
            (int) $payment->addon_quantity,
            null,
            null,
            (string) $payment->billing_interval,
            $unit,
            (string) $payment->currency,
        );
    }

    public function reconcileAccount(BillingAccount $account): void
    {
        $organizationId = (int) $account->organization_id;

        if (
            ! $account->provider_subscription_id
            || in_array($account->status, ['canceled', 'incomplete_expired'], true)
        ) {
            $this->deactivateAll($organizationId);

            return;
        }

        $this->reconcileSubscription(
            $account,
            $this->gateway->subscription((string) $account->provider_subscription_id),
        );
    }

    /**
     * Reconcile a Stripe subscription payload without performing another
     * provider request. This is used by subscription webhooks so add-on
     * entitlement changes become available immediately and the base plan does
     * not depend on Stripe item ordering.
     *
     * @param  array<string, mixed>  $subscription
     */
    public function reconcileSubscription(
        BillingAccount $account,
        array $subscription,
    ): void {
        $organizationId = (int) $account->organization_id;
        $status = (string) ($subscription['status'] ?? $account->status ?? '');

        if (in_array($status, ['canceled', 'incomplete_expired'], true)) {
            $this->deactivateAll($organizationId);

            return;
        }

        $items = data_get($subscription, 'items.data', []);
        $items = is_array($items) ? $items : [];
        $catalog = (array) config('billing_growth.addons', []);
        $seen = [];
        $baseItem = null;
        $basePlanKey = null;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $price = is_array($item['price'] ?? null)
                ? $item['price']
                : [];
            $priceId = trim((string) ($price['id'] ?? ''));
            $lookupKey = trim((string) ($price['lookup_key'] ?? ''));
            $detectedPlan = $this->gateway->planForPrice($priceId);

            if ($detectedPlan && $baseItem === null) {
                $baseItem = $item;
                $basePlanKey = $detectedPlan;
            }

            $addonKey = $this->addonKeyForPrice($priceId, $lookupKey, $catalog);

            if (! $addonKey) {
                continue;
            }

            $seen[] = $addonKey;
            $this->persistAddon(
                $organizationId,
                $addonKey,
                max(0, (int) ($item['quantity'] ?? 0)),
                $item['id'] ?? null,
                $priceId !== '' ? $priceId : null,
                data_get($price, 'recurring.interval'),
                max(0, (int) ($price['unit_amount'] ?? 0)),
                strtoupper((string) ($price['currency'] ?? 'USD')),
            );
        }

        if (is_array($baseItem)) {
            $basePrice = is_array($baseItem['price'] ?? null)
                ? $baseItem['price']
                : [];

            BillingAccount::query()
                ->whereKey($account->id)
                ->update([
                    'plan_key' => $basePlanKey ?: $account->plan_key,
                    'price_id' => trim((string) ($basePrice['id'] ?? '')) ?: $account->price_id,
                    'quantity' => max(1, (int) ($baseItem['quantity'] ?? 1)),
                    'amount_minor' => isset($basePrice['unit_amount'])
                        ? max(0, (int) $basePrice['unit_amount'])
                        : $account->amount_minor,
                    'currency' => isset($basePrice['currency'])
                        ? strtoupper((string) $basePrice['currency'])
                        : $account->currency,
                    'billing_interval' => data_get($basePrice, 'recurring.interval')
                        ?: $account->billing_interval,
                    'updated_at' => now(),
                ]);
        }

        $inactive = DB::table('billing_growth_addons')
            ->where('organization_id', $organizationId)
            ->when($seen !== [], fn ($query) => $query->whereNotIn('addon_key', $seen))
            ->get(['addon_key']);

        foreach ($inactive as $row) {
            DB::table('billing_growth_addons')
                ->where('organization_id', $organizationId)
                ->where('addon_key', $row->addon_key)
                ->update([
                    'quantity' => 0,
                    'status' => 'inactive',
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @return array<string, array{quantity:int, entitlement:int, amount_minor:int, currency:string}>
     */
    public function activeForOrganization(int $organizationId): array
    {
        $catalog = (array) config('billing_growth.addons', []);
        $rows = DB::table('billing_growth_addons')
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->where('quantity', '>', 0)
            ->get();
        $active = [];

        foreach ($rows as $row) {
            $addon = $catalog[$row->addon_key] ?? null;

            if (! is_array($addon)) {
                continue;
            }

            $providerQuantity = max(0, (int) $row->quantity);
            $perUnit = max(0, (int) ($addon['quantity'] ?? 0));
            $active[(string) $row->addon_key] = [
                'quantity' => $providerQuantity,
                'entitlement' => $providerQuantity * $perUnit,
                'amount_minor' => max(0, (int) $row->amount_minor),
                'currency' => strtoupper((string) $row->currency),
            ];
        }

        return $active;
    }

    /** @return list<array<string, mixed>> */
    public function publicCatalog(?string $interval = null, int $organizationId = 0): array
    {
        $interval = in_array($interval, ['month', 'year'], true) ? $interval : 'month';
        $active = $organizationId > 0
            ? $this->activeForOrganization($organizationId)
            : [];
        $catalog = [];

        foreach ((array) config('billing_growth.addons', []) as $key => $addon) {
            if (! is_array($addon) || ($addon['customer_visible'] ?? true) === false) {
                continue;
            }

            $price = $addon['prices'][$interval] ?? [];
            $price = is_array($price) ? $price : [];
            $unitAmount = max(0, (int) ($price['amount_minor'] ?? 0));
            $unitEntitlement = max(0, (int) ($addon['quantity'] ?? 0));
            $displayBundleQuantity = max(1, (int) ($addon['display_bundle_quantity'] ?? 1));
            $displayAmount = $unitAmount * $displayBundleQuantity;
            $displayEntitlement = $unitEntitlement * $displayBundleQuantity;
            $activeQuantity = (int) ($active[$key]['quantity'] ?? 0);

            $catalog[] = [
                'key' => (string) $key,
                'name_ar' => (string) ($addon['name_ar'] ?? $key),
                'name_en' => (string) ($addon['name_en'] ?? $key),
                'description_ar' => (string) ($addon['description_ar'] ?? ''),
                'description_en' => (string) ($addon['description_en'] ?? ''),
                'unit' => (string) ($addon['unit'] ?? ''),
                'quantity_per_pack' => $displayEntitlement,
                'unit_quantity' => $unitEntitlement,
                'display_bundle_quantity' => $displayBundleQuantity,
                'amount_minor' => $displayAmount,
                'unit_amount_minor' => $unitAmount,
                'currency' => strtoupper((string) ($addon['currency'] ?? 'USD')),
                'interval' => $interval,
                'active_quantity' => $activeQuantity,
                'active_entitlement' => (int) ($active[$key]['entitlement'] ?? 0),
                'max_quantity' => max(1, (int) ($addon['max_quantity'] ?? 100)),
                'available' => $unitAmount > 0,
            ];
        }

        return $catalog;
    }

    /**
     * @param  array<string, mixed>  $catalog
     */
    private function addonKeyForPrice(
        string $priceId,
        string $lookupKey,
        array $catalog,
    ): ?string {
        foreach ($catalog as $key => $addon) {
            if (! is_array($addon)) {
                continue;
            }

            foreach ((array) ($addon['prices'] ?? []) as $price) {
                if (! is_array($price)) {
                    continue;
                }

                $configuredPriceId = trim((string) ($price['price_id'] ?? ''));
                $configuredLookupKey = trim((string) ($price['lookup_key'] ?? ''));

                if (
                    ($priceId !== '' && $configuredPriceId !== '' && hash_equals($configuredPriceId, $priceId))
                    || ($lookupKey !== '' && $configuredLookupKey !== '' && hash_equals($configuredLookupKey, $lookupKey))
                ) {
                    return (string) $key;
                }
            }
        }

        return null;
    }

    /** @param array<string, mixed> $result */
    private function persistResult(
        int $organizationId,
        string $addonKey,
        array $result,
    ): void {
        if ((bool) ($result['pending'] ?? false)) {
            return;
        }

        $this->persistAddon(
            $organizationId,
            $addonKey,
            max(0, (int) ($result['quantity'] ?? 0)),
            $result['subscription_item_id'] ?? null,
            $result['price_id'] ?? null,
            $result['billing_interval'] ?? null,
            max(0, (int) ($result['amount_minor'] ?? 0)),
            strtoupper((string) ($result['currency'] ?? 'USD')),
        );
    }

    private function account(Organization $organization): BillingAccount
    {
        $account = BillingAccount::query()
            ->where('organization_id', $organization->id)
            ->first();

        if (! $account?->provider_subscription_id) {
            throw new RuntimeException('No active subscription can receive add-ons.');
        }

        return $account;
    }

    private function persistAddon(
        int $organizationId,
        string $addonKey,
        int $quantity,
        mixed $subscriptionItemId,
        mixed $priceId,
        mixed $interval,
        int $amountMinor,
        string $currency,
    ): void {
        $existing = DB::table('billing_growth_addons')
            ->where('organization_id', $organizationId)
            ->where('addon_key', $addonKey)
            ->first();

        DB::table('billing_growth_addons')->updateOrInsert(
            [
                'organization_id' => $organizationId,
                'addon_key' => $addonKey,
            ],
            [
                'quantity' => $quantity,
                'status' => $quantity > 0 ? 'active' : 'inactive',
                'provider_subscription_item_id' => $subscriptionItemId,
                'price_id' => $priceId,
                'billing_interval' => $interval,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'created_at' => $existing?->created_at ?: now(),
                'updated_at' => now(),
            ],
        );
    }

    private function deactivateAll(int $organizationId): void
    {
        DB::table('billing_growth_addons')
            ->where('organization_id', $organizationId)
            ->update([
                'quantity' => 0,
                'status' => 'inactive',
                'updated_at' => now(),
            ]);
    }
}
