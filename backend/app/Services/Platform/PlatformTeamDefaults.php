<?php

namespace App\Services\Platform;

use App\Models\PlatformSetting;

/**
 * Starting values for the add-staff form, editable from platform settings.
 */
final class PlatformTeamDefaults
{
    /**
     * @return array{commission_rate: string, commission_months: string, currency: string}
     */
    public static function values(): array
    {
        return [
            'commission_rate' => (string) PlatformSetting::read('team.commission_rate', '10'),
            'commission_months' => (string) PlatformSetting::read('team.commission_months', '12'),
            'currency' => (string) PlatformSetting::read('team.currency', 'USD'),
        ];
    }
}
