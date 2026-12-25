<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for InventoryTransferWorkflowController::store.
 */
class StoreInventoryTransferWorkflowRequest extends FormRequest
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
            'product_id' => ['required', 'integer'],
            'source_warehouse_id' => ['required', 'integer', 'different:destination_warehouse_id'],
            'destination_warehouse_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999', 'regex:/^\\d+(\\.\\d{1,4})?$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
