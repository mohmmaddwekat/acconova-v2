<?php

namespace App\Http\Requests\Mcp;

use Illuminate\Validation\Rule;

class CreateMcpTokenRequest extends McpAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'kind' => ['required', Rule::in(['agent', 'partner'])],
            'mode' => ['required', Rule::in(['read', 'write', 'approve'])],
            'scopes' => ['required', 'array', 'min:1', 'max:100'],
            'scopes.*' => ['required', 'string', 'max:120'],
            'daily_call_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'monthly_call_limit' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
