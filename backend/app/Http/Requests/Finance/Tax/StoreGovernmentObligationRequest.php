<?php

namespace App\Http\Requests\Finance\Tax;

use App\Models\TaxRule;
use Illuminate\Validation\Rule;

class StoreGovernmentObligationRequest extends ManageTaxesRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tax_rule_id' => ['nullable', 'integer'],
            'authority_name' => ['required', 'string', 'max:200'],
            'title' => ['required', 'string', 'max:200'],
            'obligation_type' => ['required', Rule::in(['vat', 'sales_tax', 'gst', 'withholding', 'payroll', 'corporate', 'customs', 'excise', 'property', 'government_fee', 'other'])],
            'country_code' => ['required', 'regex:/^[A-Z]{2}$/'],
            'region_code' => ['nullable', 'string', 'max:80'],
            'period_start' => ['nullable', 'date_format:Y-m-d'],
            'period_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function passedValidation(): void
    {
        if ($this->validated('tax_rule_id')) {
            TaxRule::query()->findOrFail($this->validated('tax_rule_id'));
        }
    }
}
