<?php

namespace App\Queries\Analytics;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class DashboardPreferenceQuery
{
    public const DEFAULT_LAYOUT = [
        'kpi_targets',
        'trend_comparison',
        'profitability',
        'morning_actions',
        'exceptions',
        'changed_today',
    ];

    /**
     * The user's saved layout, falling back to the default one.
     *
     * @return array{layout: list<string>, exception_only: bool}
     */
    public function forUser(User $user): array
    {
        $preference = DB::table('dashboard_preferences')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('user_id', $user->id)
            ->first();

        return [
            'layout' => $preference?->layout ? json_decode($preference->layout, true) : self::DEFAULT_LAYOUT,
            'exception_only' => (bool) ($preference ? $preference->exception_only : false),
        ];
    }
}
