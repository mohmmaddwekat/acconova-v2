<?php

namespace App\Actions\Account;

use App\Services\Security\PasswordSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RevokeOtherSessions
{
    public function __construct(private PasswordSecurityService $passwords) {}

    /**
     * Rotate the remember token and revoke every session and API token except
     * the current session.
     */
    public function execute(Request $request): void
    {
        $user = $request->user();

        $user->forceFill(['remember_token' => Str::random(60)])->save();

        $this->passwords->revokeOtherSessions($user, $request);
        $this->passwords->revokePassportTokens($user);
    }
}
