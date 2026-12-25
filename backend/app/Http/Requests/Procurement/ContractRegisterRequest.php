<?php

namespace App\Http\Requests\Procurement;

class ContractRegisterRequest extends ContractRequest
{
    protected array $permissions = [];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['contract' => ['nullable', 'integer', 'min:1']];
    }
}
