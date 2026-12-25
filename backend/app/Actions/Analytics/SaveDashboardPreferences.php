<?php

namespace App\Actions\Analytics;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SaveDashboardPreferences
{
    /**
     * @param  array{layout: list<string>, exception_only: bool}  $data
     * @return array{layout: list<string>, exception_only: bool}
     */
    public function execute(User $user, array $data): array
    {
        $layout = collect($data['layout'])->unique()->values()->all();

        DB::table('dashboard_preferences')->updateOrInsert([
            'organization_id' => app(TenantContext::class)->id(),
            'user_id' => $user->id,
        ], [
            'layout' => json_encode($layout, JSON_THROW_ON_ERROR),
            'exception_only' => $data['exception_only'],
            'updated_at' => now(),
            'created_at' => now(),
        ]);

        return ['layout' => $layout, 'exception_only' => $data['exception_only']];
    }
}
