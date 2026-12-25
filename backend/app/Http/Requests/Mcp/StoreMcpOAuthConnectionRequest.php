<?php

namespace App\Http\Requests\Mcp;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validated input for McpOAuthConnectionController::store.
 */
class StoreMcpOAuthConnectionRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'provider' => ['required', Rule::in(['chatgpt', 'claude', 'cursor', 'custom'])],
            'mode' => ['required', Rule::in(['read', 'write', 'approve'])],
            'scopes' => ['required', 'array', 'min:1', 'max:100'],
            'scopes.*' => ['string', 'max:120'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
