<?php

namespace App\Http\Requests\Staff;

class CorrectStaffAdjustmentRequest extends StaffCorrectionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'label' => ['sometimes', 'required', 'string', 'max:255'],
            'amount' => ['sometimes', 'numeric', 'gt:0', 'max:999999999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'starts_on' => ['sometimes', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
