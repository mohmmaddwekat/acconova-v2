<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\BanUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\BanPlatformUserRequest;
use App\Models\User;
use App\Queries\Platform\PlatformUserDetailQuery;
use App\Services\Platform\PlatformAudit;
use App\Services\Platform\UserSessionTerminator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformUserDetailController extends Controller
{
    public function show(Request $request, User $user, PlatformUserDetailQuery $detail): Response
    {
        return Inertia::render('Admin/UserDetail', [
            'adminEmail' => (string) $request->user()->email,
            ...$detail->screen($request->user(), $user),
        ]);
    }

    public function ban(BanPlatformUserRequest $request, User $user, BanUser $ban): JsonResponse
    {
        $ban->execute($user, $request->validated('reason'));

        return response()->json(['ok' => true]);
    }

    public function unban(User $user): JsonResponse
    {
        $user->forceFill(['banned_at' => null, 'ban_reason' => null])->save();

        PlatformAudit::record('user.unbanned', $user->email);

        return response()->json(['ok' => true]);
    }

    public function signOut(User $user, UserSessionTerminator $sessions): JsonResponse
    {
        $sessions->endSessions($user);

        PlatformAudit::record('user.signed_out', $user->email);

        return response()->json(['ok' => true]);
    }

    public function verifyEmail(User $user): JsonResponse
    {
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            PlatformAudit::record('user.email_verified', $user->email);
        }

        return response()->json(['ok' => true]);
    }
}
