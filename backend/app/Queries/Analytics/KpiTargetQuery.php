<?php

namespace App\Queries\Analytics;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class KpiTargetQuery
{
    /**
     * Find the workspace's target for a metric, period and currency.
     */
    public function matching(string $metric, string $period, ?string $currency): ?object
    {
        return DB::table('kpi_targets')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('metric', $metric)
            ->where('period', $period)
            ->when(
                $currency === null,
                fn ($query) => $query->whereNull('currency'),
                fn ($query) => $query->where('currency', $currency),
            )
            ->first();
    }

    /**
     * Return a workspace target, or abort with 404.
     */
    public function findOrFail(int $id): object
    {
        $row = DB::table('kpi_targets')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('id', $id)
            ->first();

        abort_unless($row, 404);

        return $row;
    }

    public function find(int $id): ?object
    {
        return DB::table('kpi_targets')->where('id', $id)->first();
    }
}
