<?php

namespace App\Services\Mcp;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The read-only resources an MCP client can fetch: workspace summary, the key's capabilities and its usage.
 */
class McpResourceReader
{
    private const SUMMARY_TOOL = 'business.ceo_snapshot';

    public function __construct(private TenantContext $tenant, private McpToolDirectory $directory, private McpExecutor $executor) {}

    /**
     * @param  list<string>  $visibleToolNames
     * @return array{resources: list<array<string, string>>}
     */
    public function list(array $visibleToolNames): array
    {
        $resources = [
            ['uri' => 'acconova://capabilities', 'name' => 'MCP capabilities', 'description' => 'Capabilities available to this MCP token.', 'mimeType' => 'application/json'],
            ['uri' => 'acconova://usage', 'name' => 'MCP token usage', 'description' => 'Recent MCP usage for the current token only.', 'mimeType' => 'application/json'],
        ];

        if (in_array(self::SUMMARY_TOOL, $visibleToolNames, true)) {
            array_unshift($resources, ['uri' => 'acconova://workspace/summary', 'name' => 'Workspace summary', 'description' => 'Current AccoNova workspace executive summary.', 'mimeType' => 'application/json']);
        }

        return ['resources' => $resources];
    }

    /**
     * @param  list<string>  $visibleToolNames
     * @return array{contents: list<array<string, string>>}
     */
    public function read(string $uri, ?User $user, ?object $token, array $visibleToolNames): array
    {
        $data = match ($uri) {
            'acconova://workspace/summary' => $this->summary($user, $token, $visibleToolNames),
            'acconova://capabilities' => ['tools' => $this->directory->tools($user, $token)],
            'acconova://usage' => $this->usage($token),
            default => throw new HttpException(404, 'Unknown resource URI.'),
        };

        return ['contents' => [[
            'uri' => $uri,
            'mimeType' => 'application/json',
            'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ]]];
    }

    /**
     * @param  list<string>  $visibleToolNames
     * @return array<string, mixed>
     */
    private function summary(?User $user, ?object $token, array $visibleToolNames): array
    {
        if (! in_array(self::SUMMARY_TOOL, $visibleToolNames, true)) {
            throw new HttpException(403, 'This MCP token cannot read the workspace summary.');
        }

        return $this->executor->execute(self::SUMMARY_TOOL, [], $user, $token);
    }

    /**
     * @return array{calls_30d: int, errors_30d: int, cost_units_30d: int}
     */
    private function usage(?object $token): array
    {
        $logs = fn () => DB::table('mcp_audit_logs')
            ->where('organization_id', $this->tenant->id())
            ->where('mcp_access_token_id', $token->id)
            ->where('created_at', '>=', now()->subDays(30));

        return [
            'calls_30d' => $logs()->count(),
            'errors_30d' => $logs()->where('status', 'error')->count(),
            'cost_units_30d' => (int) $logs()->sum('cost_units'),
        ];
    }
}
