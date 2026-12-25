<?php

namespace App\Http\Requests\Platform;

class RejectManualPaymentRequest extends PlatformAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'current_password' => ['required', 'current_password'],
        ];
    }
}
