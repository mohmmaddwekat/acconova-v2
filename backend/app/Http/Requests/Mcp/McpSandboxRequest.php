<?php

namespace App\Http\Requests\Mcp;

class McpSandboxRequest extends McpBusinessDataRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['tool' => ['required', 'string', 'max:120'], 'arguments' => ['nullable', 'array']];
    }
}
