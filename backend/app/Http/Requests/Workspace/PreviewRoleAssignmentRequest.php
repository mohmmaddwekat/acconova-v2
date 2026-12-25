<?php

namespace App\Http\Requests\Workspace;

class PreviewRoleAssignmentRequest extends OwnerWorkspaceRoleRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['email' => ['required', 'email']];
    }
}
