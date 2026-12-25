<?php

namespace App\Http\Requests\Procurement;

class InviteTenderSupplierRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['supplier_id' => ['required', 'integer']];
    }
}
