<?php

namespace App\Queries\Mcp;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class McpOAuthConnectionQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The workspace's OAuth connections with their key mode, scopes and expiry, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return DB::table('mcp_oauth_connections as connection')
            ->join('mcp_access_tokens as token', 'token.id', '=', 'connection.mcp_access_token_id')
            ->where('connection.organization_id', $this->tenant->id())
            ->orderByDesc('connection.created_at')
            ->get([
                'connection.id', 'connection.public_id', 'connection.name', 'connection.provider', 'connection.status',
                'connection.last_used_at', 'connection.revoked_at', 'connection.created_at',
                'token.mode', 'token.scopes', 'token.expires_at',
            ])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'public_id' => $row->public_id,
                'name' => $row->name,
                'provider' => $row->provider,
                'status' => $row->status,
                'mode' => $row->mode,
                'scopes' => json_decode((string) $row->scopes, true) ?: [],
                'endpoint_url' => url('/mcp/oauth/'.$row->public_id),
                'last_used_at' => $row->last_used_at,
                'expires_at' => $row->expires_at,
                'revoked_at' => $row->revoked_at,
                'created_at' => $row->created_at,
            ])
            ->all();
    }
}
