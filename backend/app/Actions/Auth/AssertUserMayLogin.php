<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Validation\ValidationException;

class AssertUserMayLogin
{
    /**
     * Reject suspended accounts and expired temporary passwords, even when the
     * submitted password matched.
     *
     * @throws ValidationException
     */
    public function execute(User $user): void
    {
        if ($user->banned_at !== null) {
            throw ValidationException::withMessages([
                'email' => ['This account has been suspended. Contact support.'],
            ]);
        }

        if (
            $user->must_change_password
            && $user->temporary_password_expires_at?->isPast()
        ) {
            throw ValidationException::withMessages([
                'email' => [
                    'The temporary password has expired. Request a recovery link or ask an administrator for a new temporary password.',
                ],
            ]);
        }
    }
}
