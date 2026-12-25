<?php

namespace App\Http\Requests\Finance\MiscSale;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A walk-in sale: needs sales manage and cash receive access.
 */
class StoreMiscSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        FinanceAuthorization::authorize($this->user(), 'finance.sales.manage');
        FinanceAuthorization::authorize($this->user(), 'finance.cash.receive');

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'document_discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'document_discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.unit' => ['nullable', 'string', 'max:32'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'between:0,100'],
        ];
    }
}
