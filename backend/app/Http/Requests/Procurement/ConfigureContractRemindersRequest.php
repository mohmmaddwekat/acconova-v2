<?php

namespace App\Http\Requests\Procurement;

class ConfigureContractRemindersRequest extends ContractRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean'], 'obligation_days' => ['required', 'integer', 'between:0,30']];
    }
}
