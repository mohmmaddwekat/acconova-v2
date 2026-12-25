<?php

namespace App\Http\Requests\Workspace;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Only the workspace Owner may create, edit or assign custom roles.
 */
class OwnerWorkspaceRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(TenantContext::class)->role()->value === 'owner', 403);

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
