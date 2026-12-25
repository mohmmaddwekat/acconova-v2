<?php

namespace App\Http\Requests\Procurement;

use App\Services\Workspace\WorkspaceFeaturePermissions;

/**
 * Completing an obligation needs contract management; waiving one also needs activation rights.
 */
class ResolveContractObligationRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['required', 'in:completed,waived'], 'resolution' => ['required', 'string', 'max:2000']];
    }

    protected function passedValidation(): void
    {
        if ($this->input('status') === 'waived') {
            WorkspaceFeaturePermissions::authorize($this->user(), 'finance.contracts.activate');
        }
    }
}
