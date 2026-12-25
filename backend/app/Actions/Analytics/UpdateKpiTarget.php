<?php

namespace App\Actions\Analytics;

use App\Queries\Analytics\KpiTargetQuery;
use Illuminate\Support\Facades\DB;

class UpdateKpiTarget
{
    public function __construct(private KpiTargetQuery $targets) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(int $id, array $data): object
    {
        $row = $this->targets->findOrFail($id);

        DB::table('kpi_targets')->where('id', $row->id)->update([...$data, 'updated_at' => now()]);

        return $this->targets->find((int) $row->id);
    }
}
