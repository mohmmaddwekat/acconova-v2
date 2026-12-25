<?php

namespace App\Http\Requests\Procurement;

class ViewContractPolicyHistoryRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.policy'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
