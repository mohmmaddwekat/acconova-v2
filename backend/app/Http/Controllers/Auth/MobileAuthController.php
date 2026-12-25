<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticateMobileUser;
use App\Actions\Auth\IssueMobileToken;
use App\Actions\Auth\RecordUserLogin;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Queries\Auth\MobileOrganizationsQuery;
use App\Services\Platform\LoginHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class MobileAuthController extends Controller
{
    /**
     * Authenticate and return a Passport personal access token for mobile clients.
     */
    public function login(
        LoginRequest $request,
        AuthenticateMobileUser $authenticate,
        RecordUserLogin $recordLogin,
        IssueMobileToken $issueToken,
        MobileOrganizationsQuery $organizations,
    ): JsonResponse {
        $user = $authenticate->execute($request->validated());

        LoginHistory::record($user, 'mobile');
        $recordLogin->execute($user);

        try {
            $token = $issueToken->execute($user, $request->boolean('remember', true));
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Token issuance failed. Run `passport:keys` and `passport:client --personal` on the server.',
                'code' => 'passport_not_configured',
            ], 500);
        }

        return response()->json([
            'token' => $token,
            'user' => (new UserResource($user))->resolve($request),
            'organizations' => $organizations->forUser($user),
        ]);
    }

    /**
     * Revoke the current mobile access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->token()->revoke();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    /**
     * Return the currently authenticated mobile user.
     */
    public function user(Request $request, MobileOrganizationsQuery $organizations): JsonResponse
    {
        return response()->json([
            'user' => (new UserResource($request->user()))->resolve($request),
            'organizations' => $organizations->forUser($request->user()),
        ]);
    }
}
