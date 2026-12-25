<?php

namespace App\Http\Requests\Procurement;

class PublishTenderRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:2000']];
    }
}
