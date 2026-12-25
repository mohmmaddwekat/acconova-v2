<?php

namespace App\Actions\Account;

use App\Models\User;

class UpdateProfile
{
    /**
     * Save account-owned profile or privacy fields.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, array $data): void
    {
        $user->forceFill($data)->save();
    }
}
