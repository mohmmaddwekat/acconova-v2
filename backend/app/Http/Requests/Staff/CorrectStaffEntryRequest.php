<?php

namespace App\Http\Requests\Staff;

class CorrectStaffEntryRequest extends StaffCorrectionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'amount' => ['required_if:_method,PATCH', 'sometimes', 'numeric', 'gt:0', 'max:999999999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'quantity' => ['sometimes', 'numeric', 'gt:0', 'max:9999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'occurred_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
