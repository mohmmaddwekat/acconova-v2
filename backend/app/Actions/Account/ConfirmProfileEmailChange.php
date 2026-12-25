<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConfirmProfileEmailChange
{
    /**
     * Promote the pending address to the account email when the signed link
     * belongs to this user and matches the stored pending address.
     */
    public function execute(User $authenticated, int $userId, ?string $email): void
    {
        DB::transaction(function () use ($authenticated, $userId, $email): void {
            $user = User::lockForUpdate()->findOrFail($authenticated->id);

            abort_unless($userId === $user->id && $user->pending_email === $email, 403);

            $user->forceFill([
                'email' => $user->pending_email,
                'pending_email' => null,
                'email_verified_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();
        });
    }
}
