<?php

namespace App\Http\Requests\Finance\Tax;

use App\Models\TaxRule;
use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

/**
 * Create or change a tax rule. When changing, the rule is loaded first
 * so a missing one is a 404 before validation.
 */
class SaveTaxRuleRequest extends ManageTaxesRequest
{
    public function authorize(): bool
    {
        parent::authorize();
        $this->taxRule();

        return true;
    }

    /**
     * The rule being changed, or null when creating.
     */
    public function taxRule(): ?TaxRule
    {
        $id = $this->route('taxRule');

        if ($id === null) {
            return null;
        }

        return $this->taxRuleCache ??= TaxRule::query()->findOrFail($id);
    }

    private ?TaxRule $taxRuleCache = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'code' => [
                'required',
                'string',
                'max:48',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('tax_rules', 'code')
                    ->where('organization_id', app(TenantContext::class)->id())
                    ->ignore($this->taxRule()?->id),
            ],
            'tax_type' => ['required', Rule::in(['vat', 'sales_tax', 'gst', 'withholding', 'payroll', 'corporate', 'customs', 'excise', 'property', 'other'])],
            'country_code' => ['required', 'regex:/^[A-Z]{2}$/'],
            'region_code' => ['nullable', 'string', 'max:80'],
            'applies_to' => ['required', Rule::in(['sales', 'purchases', 'both'])],
            'rate' => ['required', 'numeric', 'between:0,100'],
            'inclusive' => ['required', 'boolean'],
            'recoverable' => ['required', 'boolean'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'active' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
