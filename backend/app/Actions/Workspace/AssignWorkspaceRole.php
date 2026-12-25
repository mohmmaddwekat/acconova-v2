<?php

namespace App\Actions\Workspace;

use App\Models\Membership;
use App\Models\User;
use App\Models\WorkspaceRole;
use Illuminate\Support\Facades\DB;

class AssignWorkspaceRole
{
    /**
     * Give a member a custom workspace role. Ownership is never assignable or replaceable through this workflow.
     */
    public function execute(User $user, WorkspaceRole $role): void
    {
        DB::transaction(function () use ($user, $role): void {
            $membership = Membership::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            abort_if($membership->role->value === 'owner', 403);

            $membership->role = $role->base_role;
            $membership->workspace_role_id = $role->id;
            $membership->save();
        }, 3);
    }
}
