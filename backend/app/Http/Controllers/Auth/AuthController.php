<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticateUser;
use App\Actions\Auth\RecordUserLogin;
use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Return the current session CSRF token for the session-based JSON client.
     */
    public function csrf(Request $request): JsonResponse
    {
        return response()->json([
            'csrf_token' => $request->session()->token(),
        ]);
    }

    /**
     * Register a user, authenticate the new account, reset any stale tenant
     * selection, and rotate the session identifier against fixation attacks.
     */
    public function register(
        RegisterRequest $request,
        RegisterUser $registerUser,
        RecordUserLogin $recordLogin,
    ): JsonResponse {
        $user = $registerUser->execute($request->validated());

        Auth::login($user);
        $recordLogin->execute($user);
        $this->startFreshSession($request);

        return response()->json([
            'user' => (new UserResource($user))->resolve($request),
        ], 201);
    }

    /**
     * Authenticate validated credentials, discard any previous tenant
     * selection, and rotate the session identifier.
     */
    public function login(
        LoginRequest $request,
        AuthenticateUser $authenticateUser,
        RecordUserLogin $recordLogin,
    ): JsonResponse {
        $user = $authenticateUser->execute($request->validated());

        $recordLogin->execute($user);
        $this->startFreshSession($request);

        return response()->json([
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }

    /**
     * End authentication, clear tenant state, invalidate the old session, and
     * rotate the CSRF token before returning an empty successful response.
     */
    public function logout(Request $request): Response
    {
        Auth::logout();

        /*
         * TenantContext is request-scoped, but explicitly clearing it keeps
         * the logout boundary fail-closed even if logout is reused elsewhere.
         */
        app(TenantContext::class)->clear();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /**
     * Active organization state belongs to the authenticated identity and must
     * not survive a login transition from a previous identity; the session ID
     * is then rotated to prevent fixation.
     */
    private function startFreshSession(Request $request): void
    {
        $request->session()->forget(OrganizationAccess::SESSION_KEY);
        $request->session()->regenerate();
    }
}
