<?php

namespace App\Http\Requests\Platform;

use App\Models\User;

/**
 * Managing who is a platform admin: super admins, and the bootstrap admins listed in config for older installations.
 * Admins created from the screen cannot grant more platform access.
 */
class ManagePlatformAdminsRequest extends PlatformAdminRequest
{
    public function authorize(): bool
    {
        return self::canManage($this->user());
    }

    public static function canManage(?User $user): bool
    {
        if (! $user?->isPlatformAdmin()) {
            return false;
        }

        if ($user->platform_role === User::PLATFORM_ROLE_SUPER_ADMIN) {
            return true;
        }

        $bootstrapEmails = array_values(array_filter(array_map(
            static fn ($value): string => strtolower(trim((string) $value)),
            (array) config('platform_admin.emails', []),
        )));

        return in_array(strtolower(trim((string) $user->email)), $bootstrapEmails, true);
    }
}
