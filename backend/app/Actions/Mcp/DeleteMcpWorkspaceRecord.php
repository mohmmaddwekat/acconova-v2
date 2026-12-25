<?php

namespace App\Actions\Mcp;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class DeleteMcpWorkspaceRecord
{
    public const CONNECTIONS = 'mcp_connections';

    public const CUSTOM_TOOLS = 'mcp_custom_tools';

    public const WORKFLOWS = 'mcp_workflows';

    public function __construct(private TenantContext $tenant) {}

    /**
     * Delete one of the workspace's connections, custom tools or workflows. A missing one is a 404.
     *
     * @param  self::CONNECTIONS|self::CUSTOM_TOOLS|self::WORKFLOWS  $table
     */
    public function execute(string $table, int $id): void
    {
        abort_unless(
            in_array($table, [self::CONNECTIONS, self::CUSTOM_TOOLS, self::WORKFLOWS], true)
                && DB::table($table)->where('organization_id', $this->tenant->id())->where('id', $id)->delete(),
            404,
        );
    }
}
