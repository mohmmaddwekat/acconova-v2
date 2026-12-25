<?php

namespace App\Queries\Analytics;

use App\Services\Dashboard\DashboardAttentionInsights;
use App\Services\Dashboard\DashboardPerformanceInsights;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class DashboardOverviewQuery
{
    public function __construct(
        private DashboardPreferenceQuery $preferences,
        private DashboardPerformanceInsights $performance,
        private DashboardAttentionInsights $attention,
    ) {}

    /**
     * Everything the dashboard intelligence page shows for the signed-in user.
     *
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $user = $request->user();
        $organizationId = app(TenantContext::class)->id();

        $since = $user->previous_login_at
            ? CarbonImmutable::parse($user->previous_login_at)
            : CarbonImmutable::now()->startOfDay();

        $profitability = $this->performance->profitability($request, $organizationId);

        return [
            'preferences' => $this->preferences->forUser($user),
            'kpi_targets' => $this->performance->kpiProgress($request, $organizationId, $profitability),
            'trends' => $this->performance->trends($request, $organizationId),
            'profitability' => $profitability,
            'changed_today' => $this->attention->changedSince($request, $organizationId, $since),
            'changed_since' => $since->toIso8601String(),
            'morning_actions' => $this->attention->morningActions($request, $organizationId),
            'exceptions' => $this->attention->exceptions($request, $organizationId),
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
