<?php

namespace App\Http\Requests\Mcp;

use App\Rules\PublicHttpsHost;
use Illuminate\Validation\Rule;

class SaveMcpConnectionRequest extends McpAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'provider' => ['required', 'string', 'max:80'],
            'endpoint_url' => ['required', 'url:https', 'max:2000', new PublicHttpsHost],
            'secret' => ['nullable', 'string', 'max:8000'],
            'scopes' => ['nullable', 'array', 'max:100'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
        ];
    }
}
