<?php

namespace App\Http\Requests\Finance\Document;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Field rules shared by creating, editing and merging an invoice draft.
 * Workspace-dependent normalisation lives in FinanceDocumentPayload.
 */
abstract class FinanceDocumentInputRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => [$this->kindIsFixed() ? 'sometimes' : 'required', Rule::in(['sale_invoice', 'purchase_invoice'])],
            'party_id' => ['required', 'integer'],
            'warehouse_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'external_number' => ['nullable', 'string', 'max:96'],
            ...$this->taxSnapshotRules('seller_tax_snapshot'),
            ...$this->taxSnapshotRules('buyer_tax_snapshot'),
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'activity_type' => ['nullable', Rule::in(['trade', 'import_distribution', 'manufacturing', 'packaging', 'services', 'other'])],
            'market_type' => ['nullable', Rule::in(['local', 'import', 'export'])],
            'branch_label' => ['nullable', 'string', 'max:120'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'shipping_total' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'payment_terms' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1', 'max:250'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
            'lines.*.tax_rule_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.unit' => ['nullable', 'string', 'max:80'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'lines.*.price_status' => ['nullable', Rule::in(['estimated', 'final'])],
            'document_discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'document_discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'lines.*.discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.affects_inventory' => ['sometimes', 'boolean'],
        ];
    }

    protected function kindIsFixed(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function taxSnapshotRules(string $prefix): array
    {
        return [
            $prefix => ['nullable', 'array'],
            $prefix.'.name' => ['nullable', 'string', 'max:180'],
            $prefix.'.tax_number' => ['nullable', 'string', 'max:100'],
            $prefix.'.registration_number' => ['nullable', 'string', 'max:100'],
            $prefix.'.address' => ['nullable', 'string', 'max:255'],
            $prefix.'.city' => ['nullable', 'string', 'max:100'],
            $prefix.'.region' => ['nullable', 'string', 'max:100'],
            $prefix.'.country' => ['nullable', 'string', 'max:100'],
            $prefix.'.phone' => ['nullable', 'string', 'max:60'],
            $prefix.'.email' => ['nullable', 'email', 'max:180'],
            $prefix.'.website' => ['nullable', 'string', 'max:255'],
        ];
    }
}
