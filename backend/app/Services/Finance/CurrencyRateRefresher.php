<?php

namespace App\Services\Finance;

use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Refreshes the currencies a workspace listed in Settings from a public rates feed. On unless the workspace opted out.
 * Only the base currency code leaves the server. On any failure the saved rates stay as they are.
 */
class CurrencyRateRefresher
{
    public const FEED = 'https://open.er-api.com/v6/latest/';

    public const EVERY_HOURS = 6;

    /**
     * Units of each currency one unit of the base is worth, from the public feed. Empty when it cannot be reached.
     *
     * @return array<string, float|int>
     */
    public function ratesPerBase(string $base): array
    {
        try {
            $feed = Http::timeout(5)->get(self::FEED.strtoupper($base));

            return $feed->successful() && $feed->json('result') === 'success' ? (array) $feed->json('rates') : [];
        } catch (Throwable) {
            return [];
        }
    }

    public function refreshIfDue(Organization $organization): void
    {
        $preferences = $organization->preferences ?? [];
        $listed = (array) ($preferences['currency_rates'] ?? []);

        if (($preferences['currency_rates_auto'] ?? true) === false || $listed === []) {
            return;
        }

        $checked = $preferences['currency_rates_checked_at'] ?? null;

        if ($checked && now()->diffInHours($checked, true) < self::EVERY_HOURS) {
            return;
        }

        $preferences['currency_rates_checked_at'] = now()->toIso8601String();

        $perBase = $this->ratesPerBase((string) ($preferences['currency'] ?? 'ILS'));

        if ($perBase !== []) {
            $preferences['currency_rates'] = collect($listed)->map(function (array $row) use ($perBase): array {
                $value = (float) ($perBase[$row['code']] ?? 0);

                return $value > 0 && empty($row['manual'])
                    ? ['code' => $row['code'], 'rate' => rtrim(rtrim(number_format(1 / $value, 8, '.', ''), '0'), '.'), 'manual' => false, 'updated_at' => now()->toDateString()]
                    : $row;
            })->all();
        }

        $organization->forceFill(['preferences' => $preferences])->save();
    }
}
