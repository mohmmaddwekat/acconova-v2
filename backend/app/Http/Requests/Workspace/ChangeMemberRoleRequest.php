<?php

namespace App\Http\Requests\Workspace;

use App\Enums\OrganizationRole;
use App\Models\Membership;
use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class ChangeMemberRoleRequest extends MemberSecurityRequest
{
    protected function assertAllowed(OrganizationRole $actorRole, Membership $membership): void
    {
        abort_unless($actorRole === OrganizationRole::Owner, 403);
        abort_unless((int) $membership->organization_id === app(TenantContext::class)->id(), 404);
        abort_if($membership->role === OrganizationRole::Owner, 403);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(OrganizationRole::assignableBy(OrganizationRole::Owner))],
            'current_password' => ['required', 'current_password'],
        ];
    }
}
