<?php

namespace App\Http\Requests\Workspace;

use App\Enums\OrganizationRole;
use App\Models\Membership;
use App\Tenancy\TenantContext;

class IssueTemporaryPasswordRequest extends MemberSecurityRequest
{
    protected function assertAllowed(OrganizationRole $actorRole, Membership $membership): void
    {
        abort_unless(in_array($actorRole, [OrganizationRole::Owner, OrganizationRole::Admin], true), 403);
        abort_unless((int) $membership->organization_id === app(TenantContext::class)->id(), 404);
        abort_if((int) $membership->user_id === (int) $this->user()->id, 422, 'Use account security to change your own password.');
        abort_unless(self::canResetRole($actorRole, $membership->role), 403);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['current_password' => ['required', 'current_password']];
    }
}
