<?php

namespace App\Queries\Governance;

use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrganizationMemberQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Everyone in the workspace, by name, for use as a filter.
     *
     * @return Collection<int, object>
     */
    public function options(): Collection
    {
        return DB::table('memberships as membership')
            ->join('users as user', 'user.id', '=', 'membership.user_id')
            ->where('membership.organization_id', $this->tenant->id())
            ->orderBy('user.name')
            ->get(['user.id', 'user.name']);
    }
}
