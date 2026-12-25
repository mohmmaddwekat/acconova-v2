<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for PlatformMarketplaceController::previewGateway.
 */
class PreviewGatewayPlatformMarketplaceRequest extends FormRequest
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
        return ['capability' => ['required', 'string', 'max:60'], 'plan' => ['required', 'string', 'max:40'], 'params' => ['nullable', 'array']];
    }
}
