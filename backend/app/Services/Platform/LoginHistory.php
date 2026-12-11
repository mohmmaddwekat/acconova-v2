<?php

namespace App\Services\Platform;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Keeps a short trail of where and how each user signed in.
 */
final class LoginHistory
{
    public static function record(User $user, string $channel = 'web'): void
    {
        try {
            if (! Schema::hasTable('user_login_events')) {
                return;
            }

            $ip = request()->ip();

            $recent = DB::table('user_login_events')
                ->where('user_id', $user->id)
                ->where('ip', $ip)
                ->where('channel', $channel)
                ->where('created_at', '>=', now()->subMinutes(30))
                ->exists();

            if ($recent) {
                return;
            }

            DB::table('user_login_events')->insert([
                'user_id' => $user->id,
                'ip' => $ip,
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 255) ?: null,
                'channel' => $channel,
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
