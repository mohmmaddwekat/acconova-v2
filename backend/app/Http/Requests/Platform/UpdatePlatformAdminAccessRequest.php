<?php

namespace App\Http\Requests\Platform;

use App\Services\Platform\PlatformAccess;
use Illuminate\Validation\Rule;

class UpdatePlatformAdminAccessRequest extends ManagePlatformAdminsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preset' => ['required', Rule::in([...array_keys(PlatformAccess::presets()), 'custom'])],
            'permissions' => ['required_if:preset,custom', 'array'],
            'permissions.*' => ['string', Rule::in(PlatformAccess::sections())],
        ];
    }
}
