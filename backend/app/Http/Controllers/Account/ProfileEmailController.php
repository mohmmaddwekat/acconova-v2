<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\ConfirmProfileEmailChange;
use App\Actions\Account\RequestProfileEmailChange;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ConfirmProfileEmailChangeRequest;
use App\Http\Requests\Account\RequestProfileEmailChangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class ProfileEmailController extends Controller
{
    /**
     * Begin a verified email-address change.
     */
    public function store(RequestProfileEmailChangeRequest $request, RequestProfileEmailChange $action): JsonResponse
    {
        $action->execute($request->user(), $request->validated('email'));

        return response()->json(['saved' => true]);
    }

    /**
     * Complete a pending signed email change.
     */
    public function confirm(ConfirmProfileEmailChangeRequest $request, ConfirmProfileEmailChange $action): RedirectResponse
    {
        $action->execute($request->user(), (int) $request->query('user'), $request->query('email'));

        return redirect()->route('app.profile');
    }
}
