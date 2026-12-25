<?php

namespace App\Http\Requests\Procurement;

use Illuminate\Validation\Rule;

class ReviewPurchaseRequisitionRequest extends PurchaseRequisitionRequest
{
    protected bool $managerOnly = true;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['approved', 'rejected'])]];
    }
}
