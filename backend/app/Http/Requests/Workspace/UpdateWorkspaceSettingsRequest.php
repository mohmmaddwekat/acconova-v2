<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Validation\Rule;

class UpdateWorkspaceSettingsRequest extends WorkspaceSettingsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'currency' => ['sometimes', 'required', 'regex:/^[A-Z0-9]{3}$/'],
            'reminder_days' => ['sometimes', 'required', 'integer', 'between:0,30'],

            'legal_name' => ['sometimes', 'required', 'string', 'max:180'],
            'trade_name' => ['sometimes', 'required', 'string', 'max:180'],
            'support_email' => ['sometimes', 'nullable', 'email', 'max:180'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'commercial_registration' => ['sometimes', 'nullable', 'string', 'max:100'],
            'vat_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'licensed_operator_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'website' => ['sometimes', 'nullable', 'url', 'max:255'],
            'country' => ['sometimes', 'nullable', 'string', 'max:100'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoice_footer' => ['sometimes', 'nullable', 'string', 'max:1200'],

            'fiscal_year_start_month' => ['sometimes', 'integer', 'between:1,12'],
            'decimal_places' => ['sometimes', 'integer', 'between:1,10'],
            'rounding_method' => ['sometimes', Rule::in(['normal', 'up', 'down'])],
            'default_tax_rate' => ['sometimes', 'numeric', 'between:0,100'],
            'tax_inclusive' => ['sometimes', 'boolean'],
            'cost_method' => ['sometimes', Rule::in(['moving_average', 'fifo'])],
            'include_extra_costs' => ['sometimes', 'boolean'],
            'include_shipping_cost' => ['sometimes', 'boolean'],

            'approval_invoice_threshold' => ['sometimes', 'numeric', 'min:0', 'max:999999999999'],
            'approval_discount_percent' => ['sometimes', 'numeric', 'between:0,100'],
            'approval_payment_threshold' => ['sometimes', 'numeric', 'min:0', 'max:999999999999'],
            'inventory_reorder_lead_days' => ['sometimes', 'integer', 'between:1,365'],
            'inventory_safety_days' => ['sometimes', 'integer', 'between:0,365'],
            'staff_working_days_per_month' => ['sometimes', 'integer', 'between:20,31'],
            'absent_deduction_per_day' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999'],

            'payment_methods' => ['sometimes', 'array', 'min:1'],
            'payment_methods.*' => [
                'string',
                Rule::in([
                    'cash',
                    'bank_transfer',
                    'check',
                    'card',
                    'electronic_wallet',
                    'direct_debit',
                    'other',
                ]),
            ],
            'validate_check_date' => ['sometimes', 'boolean'],
            'post_dated_checks_pending' => ['sometimes', 'boolean'],

            'bank_accounts' => ['sometimes', 'array', 'max:50'],
            'bank_accounts.*.id' => ['required', 'string', 'max:80'],
            'bank_accounts.*.bank_name' => ['required', 'string', 'max:160'],
            'bank_accounts.*.account_name' => ['nullable', 'string', 'max:160'],
            'bank_accounts.*.iban' => ['nullable', 'string', 'max:80'],
            'bank_accounts.*.account_number' => ['nullable', 'string', 'max:80'],
            'bank_accounts.*.is_primary' => ['required', 'boolean'],

            'currency_rates' => ['sometimes', 'array', 'max:30'],
            'currency_rates_auto' => ['sometimes', 'boolean'],
            'currency_rates.*.manual' => ['sometimes', 'boolean'],
            'currency_rates.*.code' => ['required', 'string', 'regex:/^[A-Za-z0-9]{3}$/'],
            'currency_rates.*.rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],

            'invoice_template' => ['sometimes', Rule::in(['professional', 'classic', 'modern', 'simple'])],
            'purchase_template' => ['sometimes', Rule::in(['professional', 'classic', 'modern', 'simple'])],
            'receipt_template' => ['sometimes', Rule::in(['professional', 'classic', 'modern', 'simple'])],
            'invoice_accent_color' => ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'print_paper_size' => ['sometimes', Rule::in(['a4', 'letter'])],
            'print_margins' => ['sometimes', Rule::in(['normal', 'compact'])],
            'logo_position' => ['sometimes', Rule::in(['start', 'center', 'end'])],
            'show_invoice_logo' => ['sometimes', 'boolean'],
            'show_invoice_contact' => ['sometimes', 'boolean'],
            'show_invoice_tax_number' => ['sometimes', 'boolean'],
            'show_invoice_notes' => ['sometimes', 'boolean'],
            'show_invoice_qr' => ['sometimes', 'boolean'],
            'invoice_columns' => ['sometimes', 'array', 'min:1'],
            'invoice_columns.*' => [
                'string',
                Rule::in([
                    'sku',
                    'description',
                    'quantity',
                    'unit_price',
                    'discount',
                    'tax',
                    'total',
                ]),
            ],
            'invoice_prefix' => ['sometimes', 'required', 'string', 'max:16', 'regex:/^[A-Za-z0-9_-]+$/'],
            'purchase_prefix' => ['sometimes', 'required', 'string', 'max:16', 'regex:/^[A-Za-z0-9_-]+$/'],
            'receipt_prefix' => ['sometimes', 'required', 'string', 'max:16', 'regex:/^[A-Za-z0-9_-]+$/'],
            'payment_prefix' => ['sometimes', 'required', 'string', 'max:16', 'regex:/^[A-Za-z0-9_-]+$/'],
            'invoice_number_pattern' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9_{}:\\-]+$/',
                'regex:/\\{SEQ(?::\\d{1,2})?\\}/',
            ],
            'purchase_number_pattern' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9_{}:\\-]+$/',
                'regex:/\\{SEQ(?::\\d{1,2})?\\}/',
            ],
            'receipt_number_pattern' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9_{}:\\-]+$/',
                'regex:/\\{SEQ(?::\\d{1,2})?\\}/',
            ],
            'payment_number_pattern' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9_{}:\\-]+$/',
                'regex:/\\{SEQ(?::\\d{1,2})?\\}/',
            ],
            'invoice_start_number' => ['sometimes', 'integer', 'between:1,999999999'],
            'purchase_start_number' => ['sometimes', 'integer', 'between:1,999999999'],
        ];
    }
}
