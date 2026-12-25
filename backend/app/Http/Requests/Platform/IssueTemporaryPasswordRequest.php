<?php

namespace App\Http\Requests\Platform;

use App\Models\User;

/**
 * Issuing a temporary password: platform admins only, never for oneself, and only a super admin may do it for another admin
 * (never for another super admin).
 */
class IssueTemporaryPasswordRequest extends PlatformAdminRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $target = $this->route('user');

        abort_unless($actor?->isPlatformAdmin(), 403);
        abort_if((int) $actor->id === (int) $target->id, 422, 'Use your account profile to change your own password.');

        if ($target->isPlatformAdmin()) {
            abort_unless($actor->platform_role === User::PLATFORM_ROLE_SUPER_ADMIN, 403);
            abort_if($target->platform_role === User::PLATFORM_ROLE_SUPER_ADMIN, 403, 'Super admin recovery must use the account recovery flow.');
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['current_password' => ['required', 'current_password']];
    }
}
