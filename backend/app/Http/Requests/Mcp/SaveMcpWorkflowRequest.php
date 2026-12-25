<?php

namespace App\Http\Requests\Mcp;

use Illuminate\Validation\Rule;

class SaveMcpWorkflowRequest extends McpAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'trigger_type' => ['required', Rule::in(['manual', 'schedule', 'webhook', 'event'])],
            'trigger_config' => ['nullable', 'array'],
            'steps' => ['required', 'array', 'min:1', 'max:30'],
            'steps.*.tool' => ['required', 'string', 'max:120'],
            'steps.*.arguments' => ['nullable', 'array'],
            'enabled' => ['required', 'boolean'],
        ];
    }
}
