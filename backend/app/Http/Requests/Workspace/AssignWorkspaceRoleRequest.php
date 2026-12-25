<?php

namespace App\Http\Requests\Workspace;

class AssignWorkspaceRoleRequest extends OwnerWorkspaceRoleRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'confirmed_user_id' => ['required', 'integer'],
            'email' => ['required', 'email'],
            'workspace_role_id' => ['required', 'integer'],
            'current_password' => ['required', 'current_password'],
        ];
    }
}
