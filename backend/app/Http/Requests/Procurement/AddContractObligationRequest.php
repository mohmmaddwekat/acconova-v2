<?php

namespace App\Http\Requests\Procurement;

class AddContractObligationRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:180'], 'due_on' => ['required', 'date_format:Y-m-d']];
    }
}
