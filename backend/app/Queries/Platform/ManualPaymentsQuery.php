<?php

namespace App\Queries\Platform;

use App\Models\BillingAccount;
use App\Models\BillingManualPayment;
use App\Models\Organization;

/**
 * What the Manual Payments admin screen shows: the latest payments, organizations, plans and headline stats.
 */
class ManualPaymentsQuery
{
    /**
     * @return array<string, mixed>
     */
    public function screen(): array
    {
        return [
            'organizations' => Organization::query()->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (Organization $organization): array => ['id' => (int) $organization->id, 'name' => (string) $organization->name])->values()->all(),
            'plans' => $this->plans(),
            'payments' => BillingManualPayment::query()
                ->with(['organization:id,name', 'recordedBy:id,name,email', 'requestedBy:id,name,email', 'reviewedBy:id,name,email'])
                ->latest('created_at')->latest('id')->limit(150)->get()
                ->map(fn (BillingManualPayment $payment): array => self::payload($payment))->values()->all(),
            'stats' => $this->stats(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(BillingManualPayment $payment): array
    {
        return [
            'id' => (int) $payment->id,
            'organization_id' => (int) $payment->organization_id,
            'organization' => $payment->organization?->name,
            'recorded_by' => $payment->recordedBy?->email,
            'requested_by' => $payment->requestedBy?->email,
            'reviewed_by' => $payment->reviewedBy?->email,
            'receipt_number' => $payment->receipt_number,
            'method' => $payment->method,
            'reference' => $payment->reference,
            'status' => $payment->status,
            'plan_key' => $payment->plan_key,
            'billing_interval' => $payment->billing_interval,
            'addon_key' => $payment->addon_key,
            'addon_quantity' => $payment->addon_quantity,
            'period_count' => (int) $payment->period_count,
            'amount_minor' => (int) $payment->amount_minor,
            'currency' => $payment->currency,
            'service_period_start' => $payment->service_period_start?->toIso8601String(),
            'service_period_end' => $payment->service_period_end?->toIso8601String(),
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'confirmed_at' => $payment->confirmed_at?->toIso8601String(),
            'requested_at' => $payment->requested_at?->toIso8601String(),
            'reviewed_at' => $payment->reviewed_at?->toIso8601String(),
            'rejection_reason' => $payment->rejection_reason,
            'notes' => $payment->notes,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function plans(): array
    {
        return collect((array) config('billing.plans', []))->map(function ($plan, string $key): array {
            $plan = is_array($plan) ? $plan : [];

            return [
                'key' => $key,
                'name_ar' => (string) ($plan['name_ar'] ?? $key),
                'name_en' => (string) ($plan['name_en'] ?? $key),
                'currency' => (string) data_get($plan, 'display.currency', 'USD'),
                'monthly_minor' => (int) data_get($plan, 'display.month_amount_minor', 0),
                'yearly_minor' => (int) data_get($plan, 'display.year_amount_minor', 0),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, int>
     */
    private function stats(): array
    {
        $manual = fn () => BillingAccount::query()->where('billing_source', 'manual')->where('status', 'active');
        $confirmed = fn () => BillingManualPayment::query()->where('status', 'confirmed')->where('paid_at', '>=', now()->subDays(30));

        return [
            'active_manual_accounts' => $manual()->where('current_period_end', '>', now())->count(),
            'expiring_7d' => $manual()->whereBetween('current_period_end', [now(), now()->addDays(7)])->count(),
            'pending_requests' => BillingManualPayment::query()->where('status', 'pending')->count(),
            'payments_30d' => $confirmed()->count(),
            'revenue_30d_minor' => (int) $confirmed()->where('currency', 'USD')->sum('amount_minor'),
        ];
    }
}
