<?php

namespace App\Http\Requests\Finance\QuickEntry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The rows of the quick entry table. Each row type is authorized again
 * inside QuickEntryService.
 */
class StoreQuickEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.type' => ['required', Rule::in(['sale', 'purchase', 'misc', 'receipt', 'payment', 'petty', 'prod', 'staff', 'attendance', 'partner', 'savings', 'tax', 'cheque_return'])],
            'rows.*.movement_id' => ['nullable', 'integer', 'min:1'],
            'rows.*.return_confirmed' => ['nullable', 'boolean'],
            'rows.*.attendance_status' => ['nullable', Rule::in(['present', 'absent'])],
            'rows.*.financial_kind' => ['nullable', 'string', 'max:32'],
            'rows.*.financial_method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'check'])],
            'rows.*.category' => ['nullable', 'string', 'max:60'],
            'rows.*.item' => ['nullable', 'string', 'max:80'],
            'rows.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.notes' => ['nullable', 'string', 'max:1000'],
            'rows.*.product_id' => ['nullable', 'integer'],
            'rows.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.staff_id' => ['nullable', 'integer'],
            'rows.*.overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'rows.*.extra_pieces' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rows.*.extra_piece_rate' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rows.*.overtime_rate' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rows.*.day_amount_override' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'rows.*.deduction_override' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rows.*.staff_kind' => ['nullable', Rule::in(['payment', 'bonus', 'allowance', 'deduction', 'advance'])],
            'rows.*.warehouse_id' => ['nullable', 'integer'],
            'rows.*.affects_stock' => ['nullable', 'boolean'],
            'rows.*.allow_duplicate' => ['nullable', 'boolean'],
            'rows.*.settlement_discount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'rows.*.reference' => ['nullable', 'string', 'max:96'],
            'rows.*.party_id' => ['nullable', 'integer'],
            'rows.*.lines' => ['nullable', 'array', 'max:250'],
            'rows.*.lines.*.product_id' => ['required', 'integer'],
            'rows.*.lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'rows.*.lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'rows.*.tax_rule_id' => ['nullable', 'integer'],
            'rows.*.discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.payment' => ['nullable', 'array'],
            'rows.*.payment.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.payment.full' => ['nullable', 'boolean'],
            'rows.*.payment.method' => ['nullable', Rule::in(['cash', 'transfer', 'check'])],
            'rows.*.payment.endorsed_movement_id' => ['nullable', 'integer'],
            'rows.*.payment.check_number' => ['nullable', 'string', 'max:120'],
            'rows.*.payment.check_bank' => ['nullable', 'string', 'max:120'],
            'rows.*.payment.check_due_date' => ['nullable', 'date_format:Y-m-d'],
            'rows.*.payment.extra' => ['nullable', 'array', 'max:10'],
            'rows.*.payment.extra.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'rows.*.payment.extra.*.method' => ['required', Rule::in(['cash', 'transfer', 'check'])],
            'rows.*.payment.extra.*.endorsed_movement_id' => ['nullable', 'integer'],
            'rows.*.payment.extra.*.check_number' => ['nullable', 'string', 'max:120'],
            'rows.*.payment.extra.*.check_bank' => ['nullable', 'string', 'max:120'],
            'rows.*.payment.extra.*.check_due_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
