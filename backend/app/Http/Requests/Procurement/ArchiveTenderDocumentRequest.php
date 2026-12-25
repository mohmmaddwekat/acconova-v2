<?php

namespace App\Http\Requests\Procurement;

class ArchiveTenderDocumentRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.view', 'finance.tenders.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }
}
