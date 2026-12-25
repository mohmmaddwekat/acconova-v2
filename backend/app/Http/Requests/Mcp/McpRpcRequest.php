<?php

namespace App\Http\Requests\Mcp;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A JSON-RPC 2.0 call to the MCP endpoint. The key was already checked by the MCP middleware.
 */
class McpRpcRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'jsonrpc' => ['required', 'in:2.0'],
            'id' => ['nullable'],
            'method' => ['required', 'string', 'max:120'],
            'params' => ['nullable', 'array'],
        ];
    }

    /**
     * The MCP key this call was made with, if any.
     */
    public function mcpToken(): ?object
    {
        return $this->attributes->get('mcp_token');
    }
}
