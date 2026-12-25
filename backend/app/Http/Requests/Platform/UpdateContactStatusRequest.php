<?php

namespace App\Http\Requests\Platform;

use Illuminate\Validation\Rule;

class UpdateContactStatusRequest extends PlatformAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['required', 'string', Rule::in(['new', 'read', 'resolved'])]];
    }
}
