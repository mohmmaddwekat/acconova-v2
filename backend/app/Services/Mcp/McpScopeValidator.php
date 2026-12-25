<?php

namespace App\Services\Mcp;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class McpScopeValidator
{
    /**
     * Check the scopes asked for a key: every one must be a built-in tool, a capability id or a custom tool
     * of this workspace, and read-only keys cannot carry write scopes. A wildcard stands alone.
     *
     * @param  list<string>  $requestedScopes
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function validate(int $organizationId, string $mode, array $requestedScopes): array
    {
        if (in_array('*', $requestedScopes, true)) {
            return ['*'];
        }

        $builtIn = collect(McpCapabilityCatalog::tools());
        $customScopes = DB::table('mcp_custom_tools')->where('organization_id', $organizationId)->pluck('slug')
            ->map(fn (string $slug): string => 'custom.'.$slug)->all();

        $allowed = array_fill_keys([...$this->scopeNames($builtIn), ...$customScopes], true);
        $unknown = array_values(array_filter($requestedScopes, fn (string $scope): bool => ! isset($allowed[$scope])));

        if ($unknown !== []) {
            throw ValidationException::withMessages(['scopes' => ['Unknown MCP scopes: '.implode(', ', $unknown)]]);
        }

        if ($mode === 'read') {
            $writeScopes = array_fill_keys($this->scopeNames($builtIn->filter(fn (array $tool): bool => ($tool['mode'] ?? 'read') === 'write')), true);

            $customWrite = DB::table('mcp_custom_tools')->where('organization_id', $organizationId)->where('http_method', '!=', 'GET')
                ->pluck('slug')->map(fn (string $slug): string => 'custom.'.$slug)->all();

            foreach ($customWrite as $scope) {
                $writeScopes[$scope] = true;
            }

            $invalid = array_values(array_filter($requestedScopes, fn (string $scope): bool => isset($writeScopes[$scope])));

            if ($invalid !== []) {
                throw ValidationException::withMessages(['scopes' => ['Read-only MCP keys cannot include write scopes: '.implode(', ', $invalid)]]);
            }
        }

        return $requestedScopes;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $tools
     * @return list<string>
     */
    private function scopeNames($tools): array
    {
        return $tools->flatMap(fn (array $tool): array => [(string) $tool['tool'], (string) $tool['id']])->filter()->values()->all();
    }
}
