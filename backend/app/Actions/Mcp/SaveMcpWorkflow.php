<?php

namespace App\Actions\Mcp;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SaveMcpWorkflow
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Create a workflow, or update one of this workspace's.
     *
     * @param  array<string, mixed>  $data  validated workflow input
     * @return array{id: int, created: bool}
     */
    public function execute(User $user, array $data, ?int $workflowId): array
    {
        $existing = $workflowId ? DB::table('mcp_workflows')->where('organization_id', $this->tenant->id())->where('id', $workflowId)->first() : null;

        abort_if($workflowId && ! $existing, 404);

        $payload = [
            'organization_id' => $this->tenant->id(),
            'user_id' => $user->id,
            'name' => $data['name'],
            'trigger_type' => $data['trigger_type'],
            'trigger_config' => json_encode($data['trigger_config'] ?? []),
            'steps' => json_encode($data['steps']),
            'enabled' => $data['enabled'],
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('mcp_workflows')->where('id', $existing->id)->update($payload);

            return ['id' => (int) $existing->id, 'created' => false];
        }

        return ['id' => DB::table('mcp_workflows')->insertGetId([...$payload, 'created_at' => now()]), 'created' => true];
    }
}
