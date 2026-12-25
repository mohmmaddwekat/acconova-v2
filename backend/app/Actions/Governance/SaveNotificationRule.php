<?php

namespace App\Actions\Governance;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SaveNotificationRule
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Create a personal notification rule, or change the one given.
     *
     * @param  array<string, mixed>  $data  validated rule input
     */
    public function execute(User $user, array $data, ?object $existing): object
    {
        if ($existing !== null) {
            DB::table('notification_rules')->where('id', $existing->id)->update([...$data, 'updated_at' => now()]);
            $id = $existing->id;
        } else {
            $id = DB::table('notification_rules')->insertGetId([
                'organization_id' => $this->tenant->id(),
                'user_id' => $user->id,
                ...$data,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return DB::table('notification_rules')->where('id', $id)->first();
    }
}
