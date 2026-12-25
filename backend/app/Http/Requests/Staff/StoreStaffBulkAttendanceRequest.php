<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffBulkAttendanceRequest extends FormRequest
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
            'scope' => ['required', Rule::in(['selected', 'all'])],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'dates' => ['nullable', 'array', 'min:1', 'max:31'],
            'dates.*' => ['date_format:Y-m-d', 'before_or_equal:tomorrow', 'distinct'],
            'absent_dates' => ['nullable', 'array', 'max:31'],
            'absent_dates.*' => ['date_format:Y-m-d', 'distinct'],
            'status' => ['required', Rule::in(['present', 'absent'])],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:9999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'overtime_hours' => ['required', 'numeric', 'min:0', 'max:24', 'regex:/^\d+(\.\d{1,4})?$/'],
            'overtime_rate' => ['required', 'numeric', 'min:0', 'max:999999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'staff_ids' => ['required_if:scope,selected', 'array', 'max:100'],
            'staff_ids.*' => ['integer', 'distinct'],
            'overrides' => ['nullable', 'array', 'max:100'],
            'overrides.*.staff_id' => ['required', 'integer', 'distinct'],
            'overrides.*.status' => ['nullable', Rule::in(['present', 'absent'])],
            'overrides.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:9999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'overrides.*.overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:24', 'regex:/^\d+(\.\d{1,4})?$/'],
            'overrides.*.overtime_rate' => ['nullable', 'numeric', 'min:0', 'max:999999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'overrides.*.notes' => ['nullable', 'string', 'max:2000'],
            'overrides.*.extra_pieces' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'overrides.*.extra_piece_rate' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'overrides.*.deduction_override' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'overrides.*.day_amount_override' => ['nullable', 'numeric', 'gt:0', 'max:999999999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer'],
            'cursor' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
