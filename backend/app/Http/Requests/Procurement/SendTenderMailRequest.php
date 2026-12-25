<?php

namespace App\Http\Requests\Procurement;

use Illuminate\Validation\Rule;

class SendTenderMailRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.view', 'finance.tenders.manage', 'finance.tenders.email'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['invitation', 'reminder'])],
            'language' => ['required', Rule::in(['ar', 'en'])],
            'confirmed_email' => ['required', 'email', 'max:254'],
            'replace_link' => ['required', 'accepted'],
        ];
    }
}
