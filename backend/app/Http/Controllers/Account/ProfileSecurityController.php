<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\ChangeProfilePassword;
use App\Actions\Account\RevokeOtherSessions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangeProfilePasswordRequest;
use App\Http\Requests\Account\RevokeProfileSessionsRequest;
use Illuminate\Http\JsonResponse;

class ProfileSecurityController extends Controller
{
    /**
     * Change the current account password and revoke other sessions.
     */
    public function password(ChangeProfilePasswordRequest $request, ChangeProfilePassword $action): JsonResponse
    {
        $action->execute($request, $request->validated('password'));

        return response()->json(['saved' => true]);
    }

    /**
     * Revoke all database sessions except the current one.
     */
    public function sessions(RevokeProfileSessionsRequest $request, RevokeOtherSessions $action): JsonResponse
    {
        $action->execute($request);

        return response()->json(['saved' => true]);
    }
}
