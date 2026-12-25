<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffSalaryChangeRequest extends FormRequest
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
        return [
            'rate' => [
                'required',
                'numeric',
                'min:0',
                'max:999999',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],
            'basis' => [
                'nullable',
                Rule::in(['hour', 'day', 'month', 'piece']),
            ],
            'effective_on' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],
            'until_on' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:effective_on',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }
}
