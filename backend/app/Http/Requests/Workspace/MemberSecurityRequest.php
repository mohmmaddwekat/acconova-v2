<?php

namespace App\Http\Requests\Workspace;

use App\Enums\OrganizationRole;
use App\Models\Membership;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A security action on one workspace membership (route `membership`): the membership must exist and belong to the
 * workspace, and the caller must be allowed to act on it, before the password confirmation is validated.
 */
abstract class MemberSecurityRequest extends FormRequest
{
    private ?Membership $membership = null;

    public static function canResetRole(OrganizationRole $actorRole, OrganizationRole $targetRole): bool
    {
        if ($targetRole === OrganizationRole::Owner) {
            return false;
        }

        if ($actorRole === OrganizationRole::Owner) {
            return true;
        }

        return $actorRole === OrganizationRole::Admin
            && in_array($targetRole, [OrganizationRole::Manager, OrganizationRole::Accountant, OrganizationRole::Employee], true);
    }

    abstract protected function assertAllowed(OrganizationRole $actorRole, Membership $membership): void;

    public function authorize(): bool
    {
        $context = app(TenantContext::class);
        $this->membership = Membership::query()->findOrFail($this->route('membership'));
        $this->assertAllowed($context->role(), $this->membership);

        return true;
    }

    public function membership(): Membership
    {
        return $this->membership;
    }
}
