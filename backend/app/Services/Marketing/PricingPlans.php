<?php

namespace App\Services\Marketing;

use Illuminate\Support\Str;

class PricingPlans
{
    public function __construct(private MarketingSeo $seo) {}

    /**
     * The billing plans as the public pricing page shows them (prices in major units).
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return collect(config('billing.plans', []))
            ->map(fn (array $plan, string $key): array => [
                'key' => $key,
                'name' => (string) data_get($plan, 'name_en', Str::headline($key)),
                'description' => (string) data_get($plan, 'description_en', ''),
                'recommended' => (bool) data_get($plan, 'recommended', false),
                'currency' => (string) data_get($plan, 'display.currency', 'USD'),
                'monthly' => (int) data_get($plan, 'display.month_amount_minor', 0) / 100,
                'yearly' => (int) data_get($plan, 'display.year_amount_minor', 0) / 100,
                'features' => (array) data_get($plan, 'features_en', []),
            ])
            ->values()->all();
    }

    /**
     * schema.org offers for the monthly price of each plan.
     *
     * @param  list<array<string, mixed>>  $plans
     * @return list<array<string, mixed>>
     */
    public function offers(array $plans): array
    {
        return collect($plans)->map(fn (array $plan): array => [
            '@type' => 'Offer',
            'name' => $plan['name'].' monthly plan',
            'price' => number_format($plan['monthly'], 2, '.', ''),
            'priceCurrency' => $plan['currency'],
            'url' => $this->seo->absolute('/pricing'),
            'availability' => 'https://schema.org/OnlineOnly',
        ])->all();
    }
}
