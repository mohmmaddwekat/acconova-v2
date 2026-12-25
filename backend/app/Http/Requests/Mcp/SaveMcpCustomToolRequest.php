<?php

namespace App\Http\Requests\Mcp;

use App\Rules\PublicHttpsHost;
use Illuminate\Validation\Rule;

class SaveMcpCustomToolRequest extends McpAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'regex:/^[a-z][a-z0-9_.-]{1,98}$/'],
            'description' => ['nullable', 'string', 'max:1000'],
            'endpoint_url' => ['required', 'url:https', 'max:2000', new PublicHttpsHost],
            'http_method' => ['required', Rule::in(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'])],
            'input_schema' => ['nullable', 'array'],
            'headers' => ['nullable', 'array', 'max:30'],
            'headers.*' => ['string', 'max:4000'],
            'approval_required' => ['required', 'boolean'],
            'enabled' => ['required', 'boolean'],
        ];
    }
}
