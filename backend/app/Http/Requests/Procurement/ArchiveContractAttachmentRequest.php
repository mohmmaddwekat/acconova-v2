<?php

namespace App\Http\Requests\Procurement;

class ArchiveContractAttachmentRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }
}
