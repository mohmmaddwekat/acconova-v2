<?php

namespace App\Actions\Mcp;

use App\Services\Mcp\McpTokenService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class RevokeMcpOAuthConnection
{
    public function __construct(private TenantContext $tenant, private McpTokenService $tokens) {}

    /**
     * Revoke a connection together with its access key. A missing one is a 404.
     */
    public function execute(int $connectionId): void
    {
        $row = DB::table('mcp_oauth_connections')->where('organization_id', $this->tenant->id())->where('id', $connectionId)->first();
        abort_unless($row, 404);

        DB::transaction(function () use ($row): void {
            DB::table('mcp_oauth_connections')->where('id', $row->id)->update(['status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now()]);
            $this->tokens->revoke($this->tenant->id(), (int) $row->mcp_access_token_id);
        });
    }
}
