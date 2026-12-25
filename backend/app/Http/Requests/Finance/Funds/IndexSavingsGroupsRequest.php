<?php

namespace App\Http\Requests\Finance\Funds;

class IndexSavingsGroupsRequest extends ViewFundsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['group_id' => ['nullable', 'integer']];
    }
}
