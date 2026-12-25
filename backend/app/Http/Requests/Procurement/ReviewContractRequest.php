<?php

namespace App\Http\Requests\Procurement;

class ReviewContractRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.activate', 'finance.contracts.review'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['decision' => ['required', 'in:approved,rejected'], 'reason' => ['required', 'string', 'max:2000']];
    }
}
