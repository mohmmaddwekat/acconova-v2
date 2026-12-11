<?php

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Looks up the rough location of an IP address for admin screens only.
 *
 * Results are cached in the database for 30 days. Set PLATFORM_GEOIP_ENABLED=false
 * to stop IPs from ever leaving the server.
 */
final class IpLocator
{
    private bool $unavailable = false;

    /**
     * @return array{country_code: ?string, country: ?string, city: ?string, isp: ?string}|null
     */
    public function locate(?string $ip): ?array
    {
        if (! $ip || ! Schema::hasTable('ip_locations')) {
            return null;
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['country_code' => null, 'country' => 'Local network', 'city' => null, 'isp' => null];
        }

        $cached = DB::table('ip_locations')->where('ip', $ip)->first();

        if ($cached && now()->parse($cached->looked_up_at)->gt(now()->subDays(30))) {
            return $this->shape($cached);
        }

        if ($this->unavailable || ! config('platform_admin.geoip_enabled', true)) {
            return $cached ? $this->shape($cached) : null;
        }

        try {
            $response = Http::timeout(3)->acceptJson()->get('https://ipwho.is/'.$ip);
            $data = $response->json();

            if (! $response->ok() || ! ($data['success'] ?? false)) {
                $this->unavailable = true;

                return $cached ? $this->shape($cached) : null;
            }

            $row = [
                'country_code' => $data['country_code'] ?? null,
                'country' => $data['country'] ?? null,
                'city' => $data['city'] ?? null,
                'isp' => data_get($data, 'connection.isp'),
                'looked_up_at' => now(),
            ];

            DB::table('ip_locations')->updateOrInsert(['ip' => $ip], $row);

            return $this->shape((object) $row);
        } catch (Throwable) {
            $this->unavailable = true;

            return $cached ? $this->shape($cached) : null;
        }
    }

    /**
     * @return array{country_code: ?string, country: ?string, city: ?string, isp: ?string}
     */
    private function shape(object $row): array
    {
        return [
            'country_code' => $row->country_code,
            'country' => $row->country,
            'city' => $row->city,
            'isp' => $row->isp,
        ];
    }
}
