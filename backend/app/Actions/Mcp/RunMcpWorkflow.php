<?php

namespace App\Actions\Mcp;

use App\Models\User;
use App\Services\Mcp\McpExecutor;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class RunMcpWorkflow
{
    public function __construct(private TenantContext $tenant, private McpExecutor $executor) {}

    /**
     * Run an enabled workflow's steps in order as the user, stopping at the first step that needs approval.
     *
     * @return list<array<string, mixed>> one result per step run
     */
    public function execute(User $user, int $workflowId): array
    {
        $row = DB::table('mcp_workflows')->where('organization_id', $this->tenant->id())->where('id', $workflowId)->where('enabled', true)->first();
        abort_unless($row, 404);

        $results = [];

        foreach (json_decode((string) $row->steps, true) ?: [] as $index => $step) {
            $result = $this->executor->execute($step['tool'], is_array($step['arguments'] ?? null) ? $step['arguments'] : [], $user);
            $results[] = ['step' => $index + 1, 'tool' => $step['tool'], 'result' => $result];

            if (($result['status'] ?? null) === 'approval_required') {
                break;
            }
        }

        DB::table('mcp_workflows')->where('id', $row->id)->update(['last_run_at' => now(), 'updated_at' => now()]);

        return $results;
    }
}
