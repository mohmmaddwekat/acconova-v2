<?php

namespace App\Services\Platform;

use App\Models\PlatformSetting;
use Carbon\CarbonImmutable;

/**
 * The banner platform admins can show to every user of the app.
 */
final class PlatformAnnouncement
{
    public const LEVELS = ['info', 'warning', 'danger'];

    /**
     * @return array{enabled: bool, message_ar: string, message_en: string, level: string, expires_at: string|null}
     */
    public static function settings(): array
    {
        return [
            'enabled' => PlatformSetting::read('announcement.enabled') === '1',
            'message_ar' => (string) PlatformSetting::read('announcement.message_ar', ''),
            'message_en' => (string) PlatformSetting::read('announcement.message_en', ''),
            'level' => (string) PlatformSetting::read('announcement.level', 'info'),
            'expires_at' => PlatformSetting::read('announcement.expires_at') ?: null,
        ];
    }

    /**
     * The banner as users should see it right now, or null when none applies.
     *
     * @return array{message_ar: string, message_en: string, level: string, key: string}|null
     */
    public static function active(): ?array
    {
        $settings = self::settings();

        if (! $settings['enabled'] || ($settings['message_ar'] === '' && $settings['message_en'] === '')) {
            return null;
        }

        if ($settings['expires_at'] && CarbonImmutable::parse($settings['expires_at'])->isPast()) {
            return null;
        }

        return [
            'message_ar' => $settings['message_ar'] !== '' ? $settings['message_ar'] : $settings['message_en'],
            'message_en' => $settings['message_en'] !== '' ? $settings['message_en'] : $settings['message_ar'],
            'level' => in_array($settings['level'], self::LEVELS, true) ? $settings['level'] : 'info',
            'key' => substr(md5($settings['message_ar'].$settings['message_en'].$settings['level']), 0, 12),
        ];
    }
}
