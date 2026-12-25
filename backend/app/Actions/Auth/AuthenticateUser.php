<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthenticateUser
{
    public function __construct(private AssertUserMayLogin $mayLogin) {}

    /**
     * Authenticate validated credentials and return the authenticated user.
     *
     * Invalid credentials intentionally produce a validation-style 422
     * response to preserve the existing public API contract. Expired
     * temporary credentials are rejected even when their hash still matches.
     *
     * @param  array{
     *     email: string,
     *     password: string,
     *     remember?: bool
     * }  $credentials
     *
     * @throws ValidationException
     */
    public function execute(array $credentials): User
    {
        // Only the identity fields are matched against the users table; "remember" asks for a long-lived sign-in cookie.
        $remember = (bool) ($credentials['remember'] ?? false);

        if (! Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ], $remember)) {
            throw ValidationException::withMessages([
                'email' => [
                    'The provided credentials are incorrect.',
                ],
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        try {
            $this->mayLogin->execute($user);
        } catch (ValidationException $exception) {
            Auth::logout();

            throw $exception;
        }

        return $user;
    }
}
