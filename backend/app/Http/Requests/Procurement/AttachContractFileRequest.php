<?php

namespace App\Http\Requests\Procurement;

use App\Services\Procurement\ContractWorkflow;

/**
 * Upload a PDF to a contract: the contract must exist before the file is checked.
 */
class AttachContractFileRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.manage'];

    public function authorize(): bool
    {
        parent::authorize();
        abort_unless(app(ContractWorkflow::class)->contractExists((int) $this->route('contract')), 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimetypes:application/pdf', 'max:5120']];
    }
}
