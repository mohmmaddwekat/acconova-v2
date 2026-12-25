<?php

namespace App\Actions\Analytics;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class RecordDashboardVisit
{
    public function execute(User $user): void
    {
        DB::table('dashboard_visits')->updateOrInsert([
            'organization_id' => app(TenantContext::class)->id(),
            'user_id' => $user->id,
        ], [
            'last_seen_at' => now(),
            'updated_at' => now(),
            'created_at' => now(),
        ]);
    }
}
