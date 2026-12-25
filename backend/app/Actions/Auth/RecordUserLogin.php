<?php

namespace App\Actions\Auth;

use App\Models\User;

class RecordUserLogin
{
    /**
     * Remember the previous login time and stamp the current one.
     */
    public function execute(User $user): void
    {
        $user->forceFill([
            'previous_login_at' => $user->last_login_at,
            'last_login_at' => now(),
        ])->save();
    }
}
