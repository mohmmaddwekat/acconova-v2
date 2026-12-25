<?php

namespace App\Queries\Mcp;

use App\Services\Mcp\McpCapabilityCatalog;
use App\Services\Mcp\McpRowPresenter;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class McpDashboardQuery
{
    public function __construct(private TenantContext $tenant, private McpRowPresenter $presenter) {}

    /**
     * Everything the MCP admin screen shows: settings, keys, approvals, connections, tools, workflows, 30-day usage and recent logs.
     *
     * @return array<string, mixed>
     */
    public function build(bool $canAdmin): array
    {
        $settings = $this->table('mcp_workspace_settings')->first();
        $since = now()->subDays(30);
        $logs = fn (): Builder => $this->table('mcp_audit_logs')->where('created_at', '>=', $since);

        return [
            'endpoint' => url('/mcp'),
            'capabilities' => McpCapabilityCatalog::all(),
            'settings' => $settings ? $this->presenter->row($settings, ['enabled_capabilities', 'metadata']) : $this->defaultSettings(),
            'tokens' => $this->table('mcp_access_tokens')->latest()->get()->map(fn ($row) => $this->presenter->token($row))->all(),
            'approvals' => $this->table('mcp_approvals')->latest()->limit(100)->get()->map(fn ($row) => $this->presenter->row($row, ['input']))->all(),
            'connections' => $this->table('mcp_connections')->latest()->get()->map(fn ($row) => $this->presenter->row($row, ['scopes', 'metadata'], ['secret_encrypted']))->all(),
            'custom_tools' => $this->table('mcp_custom_tools')->latest()->get()->map(fn ($row) => $this->presenter->row($row, ['input_schema'], ['headers_encrypted']))->all(),
            'workflows' => $this->table('mcp_workflows')->latest()->get()->map(fn ($row) => $this->presenter->row($row, ['trigger_config', 'steps']))->all(),
            'usage' => [
                'calls_30d' => $logs()->count(),
                'errors_30d' => $logs()->where('status', 'error')->count(),
                'cost_units_30d' => (int) $logs()->sum('cost_units'),
                'by_tool' => $logs()->selectRaw('capability, COUNT(*) as calls, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as errors', ['error'])
                    ->groupBy('capability')->orderByDesc('calls')->limit(20)->get(),
            ],
            'recent_logs' => $this->table('mcp_audit_logs')->latest('created_at')->limit(100)->get()->map(fn ($row) => $this->presenter->row($row, ['input', 'output_summary']))->all(),
            'can_admin' => $canAdmin,
        ];
    }

    private function table(string $name): Builder
    {
        return DB::table($name)->where('organization_id', $this->tenant->id());
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultSettings(): array
    {
        return [
            'enabled' => true, 'allow_partner_tokens' => false, 'require_approval_for_financial_writes' => true,
            'daily_call_limit' => null, 'monthly_call_limit' => null, 'enabled_capabilities' => null,
        ];
    }
}
