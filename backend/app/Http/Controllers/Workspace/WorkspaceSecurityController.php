<?php

namespace App\Http\Controllers\Workspace;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\ChangeMemberRoleRequest;
use App\Http\Requests\Workspace\ChangeRequiredPasswordWorkspaceSecurityRequest;
use App\Http\Requests\Workspace\IssueTemporaryPasswordRequest;
use App\Http\Requests\Workspace\MemberSecurityRequest;
use App\Models\Membership;
use App\Models\User;
use App\Queries\Workspace\SecurityEventsQuery;
use App\Services\Security\PasswordSecurityService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

final class WorkspaceSecurityController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PasswordSecurityService $passwords,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $this->context->role();
        $canManageMembers = in_array($role, [OrganizationRole::Owner, OrganizationRole::Admin], true);

        $members = $canManageMembers
            ? Membership::query()
                ->with('user:id,name,email,must_change_password,temporary_password_expires_at,password_changed_at')
                ->orderBy('id')
                ->get()
                ->map(fn (Membership $membership): array => $this->presentMember($membership, $user, $role))
                ->values()
                ->all()
            : [];

        $events = app(SecurityEventsQuery::class)->recent($this->context->id(), (int) $user->id, $canManageMembers);

        return response()->json([
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'verified' => $user->email_verified_at !== null,
                'must_change_password' => (bool) $user->must_change_password,
                'temporary_password_expires_at' => $user->temporary_password_expires_at?->toIso8601String(),
                'password_changed_at' => $user->password_changed_at?->toIso8601String(),
            ],
            'workspace' => [
                'id' => $this->context->id(),
                'name' => $this->context->organization()->name,
                'role' => $role->value,
                'can_manage_members' => $canManageMembers,
                'can_promote_admin' => $role === OrganizationRole::Owner,
            ],
            'members' => $members,
            'events' => $events,
        ]);
    }

    public function issueTemporaryPassword(IssueTemporaryPasswordRequest $request, int $membership): JsonResponse
    {
        $actor = $request->user();
        $membershipRecord = $request->membership();

        $target = User::query()->findOrFail($membershipRecord->user_id);
        // Workspace membership does not confer ownership of a global account.
        // Only the recipient of the password-reset email may change its password.
        $status = Password::sendResetLink(['email' => $target->email]);

        $this->passwords->audit(
            event: 'password.recovery_requested',
            actor: $actor,
            target: $target,
            organizationId: $this->context->id(),
            request: $request,
        );

        return response()->json([
            'ok' => $status === Password::RESET_LINK_SENT,
            'message' => __($status),
        ], $status === Password::RESET_LINK_SENT ? 200 : 422);
    }

    public function updateRole(ChangeMemberRoleRequest $request, int $membership): JsonResponse
    {
        $membershipRecord = $request->membership();
        $data = $request->validated();

        $previous = $membershipRecord->role->value;
        $membershipRecord->role = OrganizationRole::from($data['role']);
        $membershipRecord->workspace_role_id = null;
        $membershipRecord->save();

        $target = User::query()->findOrFail($membershipRecord->user_id);
        $this->passwords->audit(
            event: 'workspace.role_changed',
            actor: $request->user(),
            target: $target,
            organizationId: $this->context->id(),
            request: $request,
            metadata: ['from' => $previous, 'to' => $data['role']],
        );

        return response()->json(['ok' => true, 'role' => $data['role']]);
    }

    public function changeRequiredPassword(ChangeRequiredPasswordWorkspaceSecurityRequest $request): JsonResponse
    {
        $data = $request->validated();

        abort_unless($request->user()->must_change_password, 409, 'A required password change is not active.');

        $this->passwords->completeRequiredPassword(
            user: $request->user(),
            password: $data['password'],
            request: $request,
        );

        return response()->json(['ok' => true, 'redirect' => '/app']);
    }

    public function sendRecoveryLink(Request $request): JsonResponse
    {
        $status = Password::sendResetLink(['email' => $request->user()->email]);

        $this->passwords->audit(
            event: 'password.recovery_requested',
            actor: $request->user(),
            target: $request->user(),
            organizationId: null,
            request: $request,
        );

        return response()->json([
            'ok' => $status === Password::RESET_LINK_SENT,
            'message' => __($status),
        ], $status === Password::RESET_LINK_SENT ? 200 : 422);
    }

    private function presentMember(Membership $membership, User $actor, OrganizationRole $actorRole): array
    {
        return [
            'id' => $membership->id,
            'user_id' => $membership->user_id,
            'name' => $membership->user?->name ?? '—',
            'email' => $membership->user?->email ?? '—',
            'role' => $membership->role->value,
            'must_change_password' => (bool) $membership->user?->must_change_password,
            'temporary_password_expires_at' => $membership->user?->temporary_password_expires_at?->toIso8601String(),
            'password_changed_at' => $membership->user?->password_changed_at?->toIso8601String(),
            'can_reset_password' => (int) $membership->user_id !== (int) $actor->id
                && MemberSecurityRequest::canResetRole($actorRole, $membership->role),
            'can_change_role' => $actorRole === OrganizationRole::Owner
                && $membership->role !== OrganizationRole::Owner,
        ];
    }
}
