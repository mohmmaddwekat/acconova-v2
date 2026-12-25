<?php

namespace App\Http\Requests\Platform;

class ApproveManualPaymentRequest extends PlatformAdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reference' => ['nullable', 'string', 'max:120'],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'current_password' => ['required', 'current_password'],
        ];
    }
}
