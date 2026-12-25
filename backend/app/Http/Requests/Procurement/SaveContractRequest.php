<?php

namespace App\Http\Requests\Procurement;

/**
 * Creating (no contract in the route) or editing a draft contract.
 */
class SaveContractRequest extends ContractRequest
{
    protected array $permissions = ['finance.contracts.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->route('contract') === null;
        $rules = [
            'title' => ['required', 'string', 'max:180'], 'reference' => ['nullable', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notice_days' => ['required', 'integer', 'min:0', 'max:365'], 'notes' => ['nullable', 'string', 'max:10000'],
            'value' => [$creating ? 'required_without:tender_id' : 'nullable', 'nullable', 'numeric', 'min:0', 'max:99999999999999.9999'],
        ];

        if ($creating) {
            $rules['tender_id'] = ['nullable', 'integer'];
            $rules['supplier_id'] = ['required_without:tender_id', 'nullable', 'integer'];
        }

        return $rules;
    }
}
