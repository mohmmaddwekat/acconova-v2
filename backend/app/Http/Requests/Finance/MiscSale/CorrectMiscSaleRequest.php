<?php

namespace App\Http\Requests\Finance\MiscSale;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Replace a walk-in sale: needs sales manage, document correct, cash receive and cash correct access.
 */
class CorrectMiscSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        foreach (['finance.sales.manage', 'finance.documents.correct', 'finance.cash.receive', 'finance.cash.correct'] as $permission) {
            FinanceAuthorization::authorize($this->user(), $permission);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'issue_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'document_discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'document_discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.warehouse_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.tax_rule_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.unit' => ['nullable', 'string', 'max:32'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.affects_inventory' => ['required', 'boolean'],
        ];
    }
}
