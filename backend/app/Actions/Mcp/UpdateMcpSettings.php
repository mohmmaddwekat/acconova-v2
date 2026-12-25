<?php

namespace App\Actions\Mcp;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class UpdateMcpSettings
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Save the workspace's MCP switches, call limits and enabled capabilities.
     *
     * @param  array<string, mixed>  $data  validated settings
     */
    public function execute(array $data): void
    {
        DB::table('mcp_workspace_settings')->updateOrInsert(
            ['organization_id' => $this->tenant->id()],
            [
                'enabled' => $data['enabled'],
                'allow_partner_tokens' => $data['allow_partner_tokens'],
                'require_approval_for_financial_writes' => $data['require_approval_for_financial_writes'],
                'daily_call_limit' => $data['daily_call_limit'] ?? null,
                'monthly_call_limit' => $data['monthly_call_limit'] ?? null,
                'enabled_capabilities' => isset($data['enabled_capabilities']) ? json_encode(array_values(array_unique($data['enabled_capabilities']))) : null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}
