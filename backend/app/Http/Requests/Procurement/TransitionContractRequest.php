<?php

namespace App\Http\Requests\Procurement;

class TransitionContractRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.activate'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['required', 'in:active,completed,cancelled'], 'reason' => ['required', 'string', 'max:2000']];
    }
}
