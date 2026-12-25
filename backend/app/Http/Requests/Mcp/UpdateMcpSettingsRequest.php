<?php

namespace App\Http\Requests\Mcp;

class UpdateMcpSettingsRequest extends McpAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'allow_partner_tokens' => ['required', 'boolean'],
            'require_approval_for_financial_writes' => ['required', 'boolean'],
            'daily_call_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'monthly_call_limit' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'enabled_capabilities' => ['nullable', 'array', 'max:200'],
            'enabled_capabilities.*' => ['string', 'max:120'],
        ];
    }
}
