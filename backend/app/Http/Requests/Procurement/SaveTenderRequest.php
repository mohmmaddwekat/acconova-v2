<?php

namespace App\Http\Requests\Procurement;

use Illuminate\Validation\Rule;

class SaveTenderRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['rfp', 'rfq', 'rfi'])],
            'requisition_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:180'],
            'requirements' => ['required', 'string', 'max:20000'],
            'budget' => ['nullable', 'numeric', 'min:0', 'max:999999999999', 'decimal:0,4'],
            'deadline' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'sealed' => ['required', 'boolean'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:description,product_id,quantity'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001', 'max:1000000', 'decimal:0,4'],
            'weights' => ['required', 'array:price,technical,delivery,warranty'],
            'weights.*' => ['required', 'integer', 'between:0,100'],
            'weights.price' => ['required'],
            'weights.technical' => ['required'],
            'weights.delivery' => ['required'],
            'weights.warranty' => ['required'],
        ];
    }
}
