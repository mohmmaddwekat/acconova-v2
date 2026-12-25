<?php

namespace App\Actions\Auth;

use App\Models\User;
use DateInterval;
use Laravel\Passport\Passport;

class IssueMobileToken
{
    /**
     * Issue a Passport personal access token.
     *
     * "Keep me signed in" (the default) issues the usual one-year token.
     * Without it the token only lives one day, so a shared phone is signed out
     * by the next morning. The previous lifetime is always restored.
     */
    public function execute(User $user, bool $remember): string
    {
        $previousLifetime = Passport::personalAccessTokensExpireIn();

        try {
            Passport::personalAccessTokensExpireIn(new DateInterval($remember ? 'P1Y' : 'P1D'));

            return $user->createToken('mobile')->accessToken;
        } finally {
            Passport::personalAccessTokensExpireIn($previousLifetime);
        }
    }
}
