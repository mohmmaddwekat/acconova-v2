<?php

namespace App\Services\Platform;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserSessionTerminator
{
    /**
     * Sign the user out everywhere: web sessions and API tokens.
     */
    public function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->tokens()->get()->each->revoke();
    }

    /**
     * Also cut off the user's AI-assistant (MCP) access tokens and OAuth connections.
     */
    public function revokeMcpAccess(User $user): void
    {
        DB::table('mcp_access_tokens')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        DB::table('mcp_oauth_connections')->where('user_id', $user->id)->whereNull('revoked_at')->update(['status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now()]);
    }
}
