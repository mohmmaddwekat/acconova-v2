<?php

namespace App\Actions\Platform;

use App\Models\User;
use App\Services\Platform\PlatformAudit;
use App\Services\Platform\UserSessionTerminator;

class BanUser
{
    public function __construct(private UserSessionTerminator $sessions) {}

    public function execute(User $user, string $reason): void
    {
        $user->forceFill(['banned_at' => now(), 'ban_reason' => $reason])->save();
        $this->sessions->endSessions($user);
        $this->sessions->revokeMcpAccess($user);

        PlatformAudit::record('user.banned', $user->email, ['reason' => $reason]);
    }
}
