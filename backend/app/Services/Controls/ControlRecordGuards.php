<?php

namespace App\Services\Controls;

use Illuminate\Support\Facades\DB;

/**
 * Tenant ownership checks shared by the control features.
 */
class ControlRecordGuards
{
    public function tenantRecord(
        string $table,
        int $id,
        int $organizationId,
    ): object {
        $row = DB::table($table)
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where('id', $id)
            ->first();

        abort_unless(
            $row,
            404,
        );

        return $row;
    }

    public function assertTenantRecord(
        string $table,
        int $id,
        int $organizationId,
    ): void {
        $this->tenantRecord(
            $table,
            $id,
            $organizationId,
        );
    }
}
