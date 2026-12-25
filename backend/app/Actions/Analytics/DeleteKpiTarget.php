<?php

namespace App\Actions\Analytics;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class DeleteKpiTarget
{
    public function execute(int $id): void
    {
        $deleted = DB::table('kpi_targets')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('id', $id)
            ->delete();

        abort_unless($deleted > 0, 404);
    }
}
