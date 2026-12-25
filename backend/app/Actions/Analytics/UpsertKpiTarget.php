<?php

namespace App\Actions\Analytics;

use App\Models\User;
use App\Queries\Analytics\KpiTargetQuery;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class UpsertKpiTarget
{
    public function __construct(private KpiTargetQuery $targets) {}

    /**
     * Create the target, or update the existing one for the same metric,
     * period and currency.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: object, 1: bool} the target and whether it was created
     */
    public function execute(User $user, array $data): array
    {
        $organization = app(TenantContext::class)->organization();

        $currency = $data['metric'] === 'new_customers'
            ? null
            : strtoupper($data['currency'] ?: ($organization->preferences['currency'] ?? ''));

        $existing = $this->targets->matching($data['metric'], $data['period'], $currency);

        if ($existing) {
            DB::table('kpi_targets')->where('id', $existing->id)->update([
                'target_value' => $data['target_value'],
                'active' => $data['active'],
                'updated_at' => now(),
            ]);

            return [$this->targets->find((int) $existing->id), false];
        }

        $id = DB::table('kpi_targets')->insertGetId([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            ...$data,
            'currency' => $currency,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$this->targets->find($id), true];
    }
}
