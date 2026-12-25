<?php

namespace App\Actions\Mcp;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveMcpCustomTool
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Create a custom tool, or update one of this workspace's. Headers are stored encrypted, and
     * leaving them out keeps the stored ones.
     *
     * @param  array<string, mixed>  $data  validated tool input
     * @return array{id: int, created: bool}
     *
     * @throws ValidationException when the slug is already used by another tool
     */
    public function execute(User $user, array $data, ?int $toolId): array
    {
        $orgId = $this->tenant->id();
        $existing = $toolId ? DB::table('mcp_custom_tools')->where('organization_id', $orgId)->where('id', $toolId)->first() : null;

        abort_if($toolId && ! $existing, 404);

        $duplicate = DB::table('mcp_custom_tools')->where('organization_id', $orgId)->where('slug', $data['slug'])
            ->when($existing, fn ($query) => $query->where('id', '!=', $existing->id))->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['slug' => ['This MCP tool slug already exists.']]);
        }

        $payload = [
            'organization_id' => $orgId,
            'user_id' => $user->id,
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'endpoint_url' => $data['endpoint_url'],
            'http_method' => $data['http_method'],
            'input_schema' => json_encode($data['input_schema'] ?? ['type' => 'object', 'properties' => (object) []]),
            'headers_encrypted' => ! empty($data['headers']) ? Crypt::encryptString(json_encode($data['headers'])) : ($existing->headers_encrypted ?? null),
            'approval_required' => $data['approval_required'],
            'enabled' => $data['enabled'],
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('mcp_custom_tools')->where('id', $existing->id)->update($payload);

            return ['id' => (int) $existing->id, 'created' => false];
        }

        return ['id' => DB::table('mcp_custom_tools')->insertGetId([...$payload, 'created_at' => now()]), 'created' => true];
    }
}
