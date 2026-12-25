<?php

namespace App\Http\Requests\Finance\Cash;

use Illuminate\Validation\Rule;

class UpdateCheckStatusRequest extends CorrectionPermissionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['required', Rule::in(['pending', 'cleared', 'bounced', 'cancelled'])]];
    }
}
