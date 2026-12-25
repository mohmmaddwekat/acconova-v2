<?php

namespace App\Queries\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProfilePreferenceQuery
{
    /**
     * Return the user's saved profile preferences, or null when none exist.
     *
     * @return array<string, mixed>|null
     */
    public function execute(User $user): ?array
    {
        $settings = DB::table('profile_preferences')->where('user_id', $user->id)->value('settings');

        return $settings ? json_decode($settings, true) : null;
    }
}
