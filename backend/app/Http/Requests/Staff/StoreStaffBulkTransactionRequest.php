<?php

namespace App\Http\Requests\Staff;

use App\Services\Staff\Screens\StaffBulkTransactionScreen;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffBulkTransactionRequest extends FormRequest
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
            'batch_id' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(StaffBulkTransactionScreen::KINDS)],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.staff_id' => ['required', 'integer', 'distinct'],
            'rows.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999', 'regex:/^\d+(\.\d{1,4})?$/'],
        ];
    }
}
