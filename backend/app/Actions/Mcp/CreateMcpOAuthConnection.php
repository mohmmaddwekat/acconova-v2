<?php

namespace App\Actions\Mcp;

use App\Models\User;
use App\Services\Mcp\McpTokenService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateMcpOAuthConnection
{
    public function __construct(private TenantContext $tenant, private McpTokenService $tokens) {}

    /**
     * Create an OAuth connection and the access key behind it.
     *
     * @param  array<string, mixed>  $data  validated connection input
     * @return array{id: int, public_id: string}
     */
    public function execute(User $user, array $data): array
    {
        $publicId = (string) Str::uuid();

        $created = $this->tokens->create($this->tenant->id(), $user->id, [
            'name' => 'OAuth: '.$data['name'],
            'kind' => 'agent',
            'mode' => $data['mode'],
            'scopes' => array_values(array_unique($data['scopes'])),
            'expires_at' => $data['expires_at'] ?? null,
            'metadata' => ['authentication' => 'oauth', 'provider' => $data['provider'], 'public_id' => $publicId],
        ]);

        $id = DB::table('mcp_oauth_connections')->insertGetId([
            'public_id' => $publicId,
            'organization_id' => $this->tenant->id(),
            'user_id' => $user->id,
            'mcp_access_token_id' => $created['record']->id,
            'name' => $data['name'],
            'provider' => $data['provider'],
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => $id, 'public_id' => $publicId];
    }
}
