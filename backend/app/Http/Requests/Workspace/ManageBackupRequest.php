<?php

namespace App\Http\Requests\Workspace;

use App\Enums\OrganizationRole;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Backup jobs are managed by owners and admins; restoring is for the owner alone.
 */
class ManageBackupRequest extends FormRequest
{
    protected bool $ownerOnly = false;

    public function authorize(): bool
    {
        $role = app(TenantContext::class)->role();

        abort_unless($this->ownerOnly ? $role === OrganizationRole::Owner : in_array($role, [OrganizationRole::Owner, OrganizationRole::Admin], true), 403);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
