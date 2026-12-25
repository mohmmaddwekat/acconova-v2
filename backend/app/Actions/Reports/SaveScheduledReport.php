<?php

namespace App\Actions\Reports;

use App\Services\Reports\ScheduledReportService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SaveScheduledReport
{
    public function __construct(private ScheduledReportService $reports, private TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $data  validated schedule fields
     */
    public function create(array $data): ?object
    {
        $id = DB::table('scheduled_reports')->insertGetId([
            'organization_id' => $this->tenant->id(),
            ...$data,
            'recipient_user_ids' => json_encode($data['recipient_user_ids'] ?? [], JSON_THROW_ON_ERROR),
            'active' => true,
            'last_run_at' => null,
            'next_run_at' => $this->reports->nextRunAt($data),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('scheduled_reports')->where('organization_id', $this->tenant->id())->where('id', $id)->first();
    }

    /**
     * Change the active flag or timing; an inactive schedule has no next run.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(object $current, array $data): ?object
    {
        $merged = [...((array) $current), ...$data];

        DB::table('scheduled_reports')->where('id', $current->id)->update([
            ...$data,
            'next_run_at' => ($data['active'] ?? $current->active) ? $this->reports->nextRunAt($merged) : null,
            'updated_at' => now(),
        ]);

        return DB::table('scheduled_reports')->where('id', $current->id)->first();
    }
}
