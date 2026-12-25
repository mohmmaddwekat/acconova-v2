<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\IssueTemporaryPasswordRequest;
use App\Models\User;
use App\Services\Platform\PlatformAudit;
use App\Services\Security\PasswordSecurityService;
use Illuminate\Http\JsonResponse;

final class PlatformUserSecurityController extends Controller
{
    public function __construct(
        private readonly PasswordSecurityService $passwords,
    ) {}

    public function issueTemporaryPassword(IssueTemporaryPasswordRequest $request, User $user): JsonResponse
    {
        $actor = $request->user();

        $credential = $this->passwords->issueTemporaryPassword(
            actor: $actor,
            target: $user,
            organizationId: null,
            request: $request,
        );

        PlatformAudit::record('user.temporary_password', $user->email);

        return response()->json([
            'ok' => true,
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            ...$credential,
        ]);
    }
}
