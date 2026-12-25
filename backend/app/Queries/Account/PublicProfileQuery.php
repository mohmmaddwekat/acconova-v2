<?php

namespace App\Queries\Account;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PublicProfileQuery
{
    /**
     * Return a colleague's profile data from the viewer's active workspace.
     *
     * @return array{person: User, membership: ?Membership, organization: ?string, is_online: bool}
     */
    public function execute(Request $request, int $user): array
    {
        $organizationId = $this->sharedOrganizationId($request, $user);

        $person = User::query()->find($user, [
            'id', 'name', 'email', 'phone', 'job_title', 'bio',
            'avatar_path', 'show_email', 'show_phone', 'created_at',
        ]);
        abort_if($person === null, 404);

        return [
            'person' => $person,
            'membership' => $this->memberships($organizationId)->where('user_id', $user)->first(['role', 'created_at']),
            'organization' => Organization::query()->whereKey($organizationId)->value('name'),
            'is_online' => DB::table('workspace_user_presence')
                ->where('organization_id', $organizationId)
                ->where('user_id', $user)
                ->where('last_seen_at', '>=', now()->subSeconds(45))
                ->exists(),
        ];
    }

    /**
     * Return the private avatar path of a colleague, or abort with 404.
     */
    public function avatarPath(Request $request, int $user): string
    {
        $this->sharedOrganizationId($request, $user);

        $path = User::query()->whereKey($user)->value('avatar_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return $path;
    }

    /**
     * The viewer and the requested person must both belong to the viewer's
     * active workspace; anything else is reported as not found.
     */
    private function sharedOrganizationId(Request $request, int $user): int
    {
        $organizationId = (int) $request->session()->get(OrganizationAccess::SESSION_KEY);

        abort_if($organizationId <= 0, 404);

        $ids = array_values(array_unique([(int) $request->user()->id, $user]));

        $members = $this->memberships($organizationId)->whereIn('user_id', $ids)->distinct()->count('user_id');

        abort_unless($members === count($ids), 404);

        return $organizationId;
    }

    /**
     * Memberships of one workspace, scoped explicitly by the session workspace
     * instead of the ambient tenant context.
     *
     * @return Builder<Membership>
     */
    private function memberships(int $organizationId): Builder
    {
        return Membership::withoutGlobalScope('organization')->where('organization_id', $organizationId);
    }
}
