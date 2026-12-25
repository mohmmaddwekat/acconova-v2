<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveProfilePreferences
{
    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function execute(User $user, array $settings): array
    {
        DB::table('profile_preferences')->updateOrInsert(
            ['user_id' => $user->id],
            ['settings' => json_encode($settings), 'created_at' => now(), 'updated_at' => now()],
        );

        return $settings;
    }
}
