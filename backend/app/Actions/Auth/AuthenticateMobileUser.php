<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticateMobileUser
{
    public function __construct(private AssertUserMayLogin $mayLogin) {}

    /**
     * Check mobile credentials and return the user.
     *
     * Intentionally avoids Auth::attempt() to skip web-session regeneration,
     * which causes session-fixation errors in stateless API contexts.
     *
     * @param  array{email: string, password: string}  $credentials
     *
     * @throws ValidationException
     */
    public function execute(array $credentials): User
    {
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $this->mayLogin->execute($user);

        return $user;
    }
}
