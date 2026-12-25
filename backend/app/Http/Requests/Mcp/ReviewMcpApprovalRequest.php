<?php

namespace App\Http\Requests\Mcp;

class ReviewMcpApprovalRequest extends McpAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['note' => ['nullable', 'string', 'max:1000']];
    }
}
