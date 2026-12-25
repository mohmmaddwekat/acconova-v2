<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\SendPasswordResetLink;
use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use Illuminate\Http\JsonResponse;

class PasswordResetLinkController extends Controller
{
    /**
     * Request a reset link without disclosing whether the account exists.
     */
    public function store(
        ForgotPasswordRequest $request,
        SendPasswordResetLink $sendPasswordResetLink,
    ): JsonResponse {
        $sendPasswordResetLink->execute(
            $request->validated('email'),
        );

        return response()->json([
            'message' => 'If an account exists, a password reset link will be sent to your email address.',
        ]);
    }
}
