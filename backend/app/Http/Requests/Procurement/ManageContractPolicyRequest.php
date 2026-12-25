<?php

namespace App\Http\Requests\Procurement;

class ManageContractPolicyRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.policy'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['activation_required' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:2000']];
    }
}
