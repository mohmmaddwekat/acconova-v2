<?php

namespace App\Http\Requests\Workspace;

use App\Services\Workspace\WorkspacePermissions;
use App\Services\Workspace\WorkspaceRoleCatalog;
use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveWorkspaceRoleRequest extends OwnerWorkspaceRoleRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('workspace_roles', 'name')
                    ->where('organization_id', app(TenantContext::class)->id())
                    ->ignore($this->route('workspaceRole')),
            ],
            'is_custom' => ['sometimes', 'boolean'],
            'base_role' => ['required', Rule::in(['manager', 'accountant', 'employee'])],
            'preset_key' => ['nullable', 'string', Rule::in(array_keys(WorkspaceRoleCatalog::presets()))],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(WorkspacePermissions::keys())],
        ];
    }
}
