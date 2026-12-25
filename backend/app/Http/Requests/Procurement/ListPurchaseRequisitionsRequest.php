<?php

namespace App\Http\Requests\Procurement;

use Illuminate\Validation\Rule;

class ListPurchaseRequisitionsRequest extends PurchaseRequisitionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'converted', 'all'])]];
    }

    public function status(): string
    {
        return $this->validated('status') ?? 'all';
    }
}
