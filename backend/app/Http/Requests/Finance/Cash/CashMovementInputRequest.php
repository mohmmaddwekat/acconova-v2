<?php

namespace App\Http\Requests\Finance\Cash;

use Illuminate\Validation\Rule;

/**
 * Field rules shared by creating and editing a cash movement draft.
 * Workspace-dependent checks live in CashMovementPayload.
 */
abstract class CashMovementInputRequest extends CashMovementViewRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'direction' => [$this->directionIsFixed() ? 'sometimes' : 'required', Rule::in(['incoming', 'outgoing'])],
            'party_id' => ['nullable', 'integer'],
            'government_obligation_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'category' => ['required', Rule::in([
                'customer_receipt', 'supplier_payment', 'raw_material', 'goods_for_resale', 'packaging',
                'operating_expense', 'rent', 'utilities', 'shipping_customs', 'maintenance', 'marketing',
                'tax_payment', 'government_fee', 'loan', 'capital', 'asset_purchase', 'asset_sale',
                'refund', 'other_income', 'other_expense', 'other',
            ])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'check', 'card', 'electronic_wallet', 'direct_debit', 'other'])],
            'account_label' => ['nullable', 'string', 'max:160'],
            'branch_label' => ['nullable', 'string', 'max:120'],
            'cost_center' => ['nullable', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:160'],
            'check_number' => ['nullable', 'required_if:method,check', 'string', 'max:120'],
            'check_bank' => ['nullable', 'required_if:method,check', 'string', 'max:160'],
            'check_due_date' => ['nullable', 'required_if:method,check', 'date_format:Y-m-d'],
            'check_status' => ['nullable', Rule::in(['pending', 'cleared', 'bounced', 'cancelled'])],
            'method_details' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'allocations' => ['sometimes', 'array', 'max:250'],
            'allocations.*.financial_document_id' => ['required', 'integer'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ];
    }

    protected function directionIsFixed(): bool
    {
        return false;
    }
}
