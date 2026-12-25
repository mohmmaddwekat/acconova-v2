<?php

namespace App\Http\Requests\Platform;

class AddPlatformAdminRequest extends ManagePlatformAdminsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['user_id' => ['required', 'integer', 'exists:users,id']];
    }
}
