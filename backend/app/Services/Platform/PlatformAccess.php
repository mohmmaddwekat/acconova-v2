<?php

namespace App\Services\Platform;

use App\Models\User;

/**
 * Decides which sections of the platform admin a given admin may open.
 */
final class PlatformAccess
{
    /**
     * @return list<string>
     */
    public static function sections(): array
    {
        return array_values((array) config('platform_roles.sections', []));
    }

    /**
     * @return array<string, list<string>>
     */
    public static function presets(): array
    {
        return (array) config('platform_roles.presets', []);
    }

    /**
     * Sections the admin may open. Super admins and admins with no stored
     * restriction keep everything.
     *
     * @return list<string>
     */
    public static function keysFor(User $user): array
    {
        if (! $user->isPlatformAdmin()) {
            return [];
        }

        $stored = $user->platform_role === User::PLATFORM_ROLE_SUPER_ADMIN
            ? null
            : $user->platform_permissions;

        if (! is_array($stored)) {
            return self::sections();
        }

        return array_values(array_intersect(self::sections(), $stored));
    }

    public static function allows(User $user, string $section): bool
    {
        return in_array($section, self::keysFor($user), true);
    }

    /**
     * Name of the preset whose sections equal the admin's, "custom" when none
     * matches and "full" when the admin is unrestricted.
     */
    public static function presetFor(User $user): string
    {
        $stored = $user->platform_permissions;

        if (! is_array($stored)) {
            return 'full';
        }

        foreach (self::presets() as $name => $sections) {
            if ($name !== 'full' && self::sameSet($sections, $stored)) {
                return $name;
            }
        }

        return self::sameSet(self::presets()['full'] ?? [], $stored) ? 'full' : 'custom';
    }

    /**
     * @param  list<string>  $first
     * @param  list<string>  $second
     */
    private static function sameSet(array $first, array $second): bool
    {
        sort($first);
        sort($second);

        return $first === array_values($second);
    }
}
