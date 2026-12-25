<?php

namespace App\Services\Mcp;

use App\Models\User;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The MCP tools one key and user may see: built-in tools and the workspace's custom tools, filtered by
 * permission, key scopes, key mode and the workspace's enabled capabilities.
 */
class McpToolDirectory
{
    public function __construct(private TenantContext $tenant, private McpTokenService $tokens) {}

    /**
     * Tool definitions for tools/list.
     *
     * @return list<array<string, mixed>>
     */
    public function tools(?User $user, ?object $token): array
    {
        $builtIn = $this->builtIn($user, $token)->map(fn (array $tool): array => [
            'name' => $tool['tool'],
            'title' => $tool['title_en'],
            'description' => $tool['description'],
            'inputSchema' => $tool['inputSchema'],
            'annotations' => [
                'readOnlyHint' => $tool['mode'] === 'read',
                'destructiveHint' => false,
                'idempotentHint' => $tool['mode'] === 'read',
                'openWorldHint' => false,
            ],
        ]);

        $custom = $this->custom($token)->map(fn ($tool): array => [
            'name' => 'custom.'.$tool->slug,
            'title' => $tool->name,
            'description' => $tool->description ?: 'Custom AccoNova MCP tool',
            'inputSchema' => $tool->input_schema ? (json_decode($tool->input_schema, true) ?: ['type' => 'object']) : ['type' => 'object'],
            'annotations' => [
                'readOnlyHint' => strtoupper((string) $tool->http_method) === 'GET',
                'destructiveHint' => false,
                'idempotentHint' => strtoupper((string) $tool->http_method) === 'GET',
                'openWorldHint' => true,
            ],
        ]);

        return $builtIn->concat($custom)->values()->all();
    }

    /**
     * @return list<string>
     */
    public function visibleNames(?User $user, ?object $token): array
    {
        return $this->builtIn($user, $token)->pluck('tool')->filter()->values()
            ->concat($this->custom($token)->map(fn ($tool): string => 'custom.'.$tool->slug))
            ->values()->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function builtIn(?User $user, ?object $token): Collection
    {
        $enabled = $this->enabledCapabilities();

        return collect(McpCapabilityCatalog::tools())->filter(fn (array $tool): bool => $this->canDiscover($tool, $user, $token, $enabled))->values();
    }

    /**
     * Enabled custom tools the key may use. Read-only keys only see GET tools.
     *
     * @return Collection<int, object>
     */
    private function custom(?object $token): Collection
    {
        return DB::table('mcp_custom_tools')->where('organization_id', $this->tenant->id())->where('enabled', true)->get()
            ->filter(function ($tool) use ($token): bool {
                if ($token && ! $this->tokens->canUse($token, 'custom.'.$tool->slug)) {
                    return false;
                }

                return ($token->mode ?? 'read') !== 'read' || strtoupper((string) $tool->http_method) === 'GET';
            })->values();
    }

    /**
     * @param  array<string, mixed>  $tool
     * @param  list<string>|null  $enabledCapabilities
     */
    private function canDiscover(array $tool, ?User $user, ?object $token, ?array $enabledCapabilities): bool
    {
        if (! $user || ! WorkspaceFeaturePermissions::allows($user, 'ai.business_data.use')) {
            return false;
        }

        $permission = $tool['permission'] ?? null;

        if ($permission && in_array($permission, WorkspaceFeaturePermissions::keys(), true) && ! WorkspaceFeaturePermissions::allows($user, $permission)) {
            return false;
        }

        if ($token && ! $this->tokens->canUse($token, (string) $tool['tool']) && ! $this->tokens->canUse($token, (string) $tool['id'])) {
            return false;
        }

        if (($token->mode ?? 'read') === 'read' && ($tool['mode'] ?? 'read') === 'write') {
            return false;
        }

        return $enabledCapabilities === null
            || in_array('*', $enabledCapabilities, true)
            || in_array((string) $tool['tool'], $enabledCapabilities, true);
    }

    /**
     * @return list<string>|null null when the workspace has not narrowed the capabilities
     */
    private function enabledCapabilities(): ?array
    {
        $settings = DB::table('mcp_workspace_settings')->where('organization_id', $this->tenant->id())->first();

        if (! $settings || ! $settings->enabled_capabilities) {
            return null;
        }

        return array_values(array_filter(json_decode((string) $settings->enabled_capabilities, true) ?: [], 'is_string'));
    }
}
