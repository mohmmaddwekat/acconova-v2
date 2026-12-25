<?php

namespace App\Services\Staff;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\StaffMember;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Notifications\StaffInvitationNotification;
use App\Support\CompanyEmailDomains;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

class StaffInvitations
{
    /**
     * Create a seven-day invitation link for an employee and email it after the transaction commits.
     */
    public function invite(string $staff, ?int $workspaceRoleId): JsonResponse
    {
        $token = Str::random(64);
        $email = '';
        DB::transaction(function () use ($staff, $workspaceRoleId, $token, &$email): void {
            $member = StaffMember::lockForUpdate()->findOrFail($staff);
            abort_unless($member->active && ! $member->user_id, 409);
            $email = strtolower(trim((string) $member->contact_email));
            abort_if($email === '', 422, 'Add the employee email to their profile before sending an invitation.');
            abort_unless(app(CompanyEmailDomains::class)->allows($email), 422, 'The invitation email must use your company domain.');
            DB::table('staff_invitations')->where('organization_id', $member->organization_id)->where('staff_member_id', $member->id)->whereNull('accepted_at')->delete();
            DB::table('staff_invitations')->insert(['organization_id' => $member->organization_id, 'staff_member_id' => $member->id, 'workspace_role_id' => $workspaceRoleId, 'email' => $email, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now()]);
        });

        $url = route('staff.invitation', ['token' => $token]);
        $payload = ['url' => $url, 'expires_in_days' => 7, 'email_sent' => false];
        $response = response()->json($payload, 201);
        $organizationName = app(TenantContext::class)->organization()->name;
        $locale = app()->getLocale();
        DB::afterCommit(function () use ($email, $url, $organizationName, $locale, $response, $payload): void {
            try {
                Notification::route('mail', $email)->notify((new StaffInvitationNotification($url, $organizationName))->locale($locale));
                $response->setData([...$payload, 'email_sent' => true]);
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return $response;
    }

    /**
     * The open, unexpired invitation for a token, or a 404.
     */
    public function lookup(string $token): object
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{64}$/', $token), 404);
        $invite = DB::table('staff_invitations')->where('token_hash', hash('sha256', $token))->whereNull('accepted_at')->where('expires_at', '>', now())->first();
        abort_unless($invite, 404);

        return $invite;
    }

    /**
     * What the invitation page shows.
     *
     * @return array{name: string, email: string, organization: string, token: string}
     */
    public function details(string $token): array
    {
        $invite = $this->lookup($token);
        $org = Organization::findOrFail($invite->organization_id);
        $staff = StaffMember::withoutGlobalScopes()->where('organization_id', $org->id)->findOrFail($invite->staff_member_id);
        abort_unless($staff->active && ! $staff->user_id, 404);

        return ['name' => $staff->name, 'email' => $invite->email, 'organization' => $org->name, 'token' => $token];
    }

    /**
     * Link the signed-in user to the employee, give them the invited role and open that workspace.
     */
    public function accept(Request $request, User $user, object $invite): string
    {
        $organization = Organization::findOrFail($invite->organization_id);
        DB::transaction(function () use ($user, $invite, $organization): void {
            $row = DB::table('staff_invitations')->where('id', $invite->id)->lockForUpdate()->first();
            abort_unless($row && ! $row->accepted_at && $row->expires_at > now()->toDateTimeString(), 409);
            $staff = StaffMember::withoutGlobalScopes()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($row->staff_member_id);
            abort_unless($staff->active && ! $staff->user_id, 409);
            abort_if(StaffMember::withoutGlobalScopes()->where('organization_id', $organization->id)->where('user_id', $user->id)->exists(), 409);
            $membership = Membership::withoutGlobalScopes()->where('organization_id', $organization->id)->where('user_id', $user->id)->lockForUpdate()->first();
            abort_if($membership && $membership->role->value === 'owner', 403);
            $role = $row->workspace_role_id ? WorkspaceRole::withoutGlobalScopes()->where('organization_id', $organization->id)->findOrFail($row->workspace_role_id) : null;
            if ($membership) {
                DB::table('memberships')->where('id', $membership->id)->update(['role' => $role?->base_role ?? 'employee', 'workspace_role_id' => $role?->id, 'updated_at' => now()]);
            } else {
                DB::table('memberships')->insert(['organization_id' => $organization->id, 'user_id' => $user->id, 'role' => $role?->base_role ?? 'employee', 'workspace_role_id' => $role?->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('staff_members')->where('id', $staff->id)->where('organization_id', $organization->id)->update(['user_id' => $user->id, 'updated_at' => now()]);
            DB::table('staff_invitations')->where('id', $row->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
        });
        $request->session()->put(OrganizationAccess::SESSION_KEY, $organization->id);
        $request->session()->forget('staff_invitation_return');

        return route('app.staff');
    }
}
