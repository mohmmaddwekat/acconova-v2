<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceInstallation;
use App\Models\MarketplaceRelease;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Serves a tool's bundle straight out of its package ZIP. The browser never gets a cookie for these requests: access
 * is a short-lived encrypted token that names one installation, and every request re-checks that it is still usable.
 */
final class MarketplaceRuntimeService
{
    private const TTL_SECONDS = 900;

    private const MIME = [
        'js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json',
        'html' => 'text/html', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'webp' => 'image/webp', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'map' => 'application/json',
    ];

    public function issueToken(MarketplaceInstallation $installation): string
    {
        $payload = Crypt::encryptString(json_encode(['i' => $installation->id, 'e' => now()->addSeconds(self::TTL_SECONDS)->timestamp]));

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    }

    /** @return array{installation: MarketplaceInstallation, release: MarketplaceRelease}|null */
    public function resolve(string $token): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString(base64_decode(str_pad(strtr($token, '-_', '+/'), (int) (ceil(strlen($token) / 4) * 4), '='), true) ?: ''), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || (int) ($data['e'] ?? 0) < now()->timestamp) {
            return null;
        }

        $installation = MarketplaceInstallation::query()->with('tool')->find((int) ($data['i'] ?? 0));

        $release = $installation === null ? null : $this->releaseFor($installation);

        return $release === null ? null : ['installation' => $installation, 'release' => $release];
    }

    /** The approved release an installation runs, or null when the tool is off, unpaid, or its release is withdrawn. */
    public function releaseFor(MarketplaceInstallation $installation): ?MarketplaceRelease
    {
        if (! $installation->enabled || ! $installation->isUsable()) {
            return null;
        }

        return $installation->tool->releases()
            ->where('version', $installation->version)
            ->whereIn('status', ['live', 'previous'])
            ->whereNotNull('permissions_approved_at')
            ->first();
    }

    /** @return array{body: string, mime: string}|null */
    public function asset(MarketplaceRelease $release, string $path): ?array
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        if ($path === '' || str_contains($path, '..') || $path === 'manifest.json') {
            return null;
        }

        $file = Storage::disk('local')->path($release->package_path);
        $zip = new ZipArchive;

        if (! is_file($file) || $zip->open($file) !== true) {
            return null;
        }

        try {
            $body = $zip->getFromName($path);
        } finally {
            $zip->close();
        }

        if ($body === false) {
            return null;
        }

        return ['body' => $body, 'mime' => self::MIME[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream'];
    }
}
