<?php

namespace App\Services\Mcp;

/**
 * Turns raw MCP table rows into API arrays: JSON columns decoded, secrets removed.
 */
class McpRowPresenter
{
    /**
     * An access token as the admin screens show it. The key itself is never included.
     *
     * @return array<string, mixed>
     */
    public function token(object $row): array
    {
        return [
            'id' => $row->id,
            'name' => $row->name,
            'kind' => $row->kind,
            'token_prefix' => $row->token_prefix,
            'mode' => $row->mode,
            'scopes' => json_decode((string) ($row->scopes ?? '[]'), true) ?: [],
            'daily_call_limit' => $row->daily_call_limit,
            'monthly_call_limit' => $row->monthly_call_limit,
            'expires_at' => $row->expires_at,
            'last_used_at' => $row->last_used_at,
            'revoked_at' => $row->revoked_at,
            'created_at' => $row->created_at,
        ];
    }

    /**
     * @param  list<string>  $jsonFields  columns to decode
     * @param  list<string>  $hidden  columns to drop
     * @return array<string, mixed>
     */
    public function row(object $row, array $jsonFields, array $hidden = []): array
    {
        $data = (array) $row;

        foreach ($hidden as $field) {
            unset($data[$field]);
        }

        foreach ($jsonFields as $field) {
            $data[$field] = isset($data[$field]) ? (json_decode((string) $data[$field], true) ?: []) : null;
        }

        return $data;
    }
}
