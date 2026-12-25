<?php

namespace App\Actions\Account;

use Illuminate\Http\Request;

class ChangeProfilePassword
{
    public function __construct(private RevokeOtherSessions $revokeOtherSessions) {}

    /**
     * Change the password, keep the current session alive on a fresh id and
     * revoke everything else.
     */
    public function execute(Request $request, string $password): void
    {
        $request->user()->forceFill(['password' => $password])->save();

        $request->session()->regenerate();

        $this->revokeOtherSessions->execute($request);
    }
}
