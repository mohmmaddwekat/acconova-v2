<?php

namespace App\Queries\Governance;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A user's own notification rules. They have no model, so they are read as plain rows.
 */
class NotificationRuleQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @return Collection<int, object>
     */
    public function forUser(User $user): Collection
    {
        return $this->owned($user)->latest('id')->get();
    }

    /**
     * One of the user's rules, or a 404.
     */
    public function findOwned(User $user, int $id): object
    {
        $row = $this->owned($user)->where('id', $id)->first();
        abort_unless($row, 404);

        return $row;
    }

    private function owned(User $user): Builder
    {
        return DB::table('notification_rules')
            ->where('organization_id', $this->tenant->id())
            ->where('user_id', $user->id);
    }
}
