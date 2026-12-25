<?php

namespace App\Actions\Mcp;

use App\Models\User;
use App\Services\Mcp\McpScopeValidator;
use App\Services\Mcp\McpTokenService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateMcpToken
{
    public function __construct(private TenantContext $tenant, private McpTokenService $tokens, private McpScopeValidator $scopes) {}

    /**
     * Create an MCP key. Partner keys need partner access switched on, and the scopes must be valid for the key's mode.
     *
     * @param  array<string, mixed>  $data  validated key input
     * @return array{token: string, record: object} the key, shown once, and its stored row
     *
     * @throws ValidationException
     */
    public function execute(User $user, array $data): array
    {
        if ($data['kind'] === 'partner') {
            $settings = DB::table('mcp_workspace_settings')->where('organization_id', $this->tenant->id())->first();

            if (! $settings || ! (bool) $settings->allow_partner_tokens) {
                throw ValidationException::withMessages(['kind' => ['Enable partner MCP access before creating partner keys.']]);
            }
        }

        $scopes = $this->scopes->validate($this->tenant->id(), (string) $data['mode'], array_values(array_unique($data['scopes'])));

        return $this->tokens->create($this->tenant->id(), $user->id, [...$data, 'scopes' => $scopes]);
    }
}
