<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for PlatformMarketplaceController::upload.
 */
class UploadPlatformMarketplaceRequest extends FormRequest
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
        return ['package' => ['required', 'file', 'max:'.(int) (config('marketplace.max_package_bytes') / 1024)]];
    }
}
