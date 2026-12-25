<?php

namespace App\Http\Requests\Finance\TaxInvoice;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Fields of a printed tax invoice, shared by saving and editing.
 */
class TaxInvoicePrintRequest extends FormRequest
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
            'customer_name' => ['nullable', 'string', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'operator_number' => ['nullable', 'string', 'max:60'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.product_name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit' => ['nullable', 'string', 'max:40'],
            'lines.*.unit_price' => ['required', 'numeric', 'gte:0', 'max:999999999'],
        ];
    }
}
