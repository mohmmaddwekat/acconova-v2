<?php

namespace App\Actions\Mcp;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SaveMcpConnection
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Create an outbound connection, or update one of this workspace's. A blank secret keeps the stored one.
     *
     * @param  array<string, mixed>  $data  validated connection input
     * @return array{id: int, created: bool}
     */
    public function execute(User $user, array $data, ?int $connectionId): array
    {
        $existing = $connectionId
            ? DB::table('mcp_connections')->where('organization_id', $this->tenant->id())->where('id', $connectionId)->first()
            : null;

        abort_if($connectionId && ! $existing, 404);

        $payload = [
            'organization_id' => $this->tenant->id(),
            'user_id' => $user->id,
            'name' => $data['name'],
            'provider' => $data['provider'],
            'endpoint_url' => $data['endpoint_url'],
            'scopes' => json_encode($data['scopes'] ?? []),
            'status' => $data['status'],
            'updated_at' => now(),
        ];

        if (($data['secret'] ?? null) !== null && $data['secret'] !== '') {
            $payload['secret_encrypted'] = Crypt::encryptString($data['secret']);
        }

        if ($existing) {
            DB::table('mcp_connections')->where('id', $existing->id)->update($payload);

            return ['id' => (int) $existing->id, 'created' => false];
        }

        return ['id' => DB::table('mcp_connections')->insertGetId([...$payload, 'created_at' => now()]), 'created' => true];
    }
}
