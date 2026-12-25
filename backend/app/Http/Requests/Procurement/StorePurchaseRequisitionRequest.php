<?php

namespace App\Http\Requests\Procurement;

class StorePurchaseRequisitionRequest extends PurchaseRequisitionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['nullable', 'integer'],
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'expected_unit_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'preferred_supplier_id' => ['nullable', 'integer'],
            'needed_by' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
