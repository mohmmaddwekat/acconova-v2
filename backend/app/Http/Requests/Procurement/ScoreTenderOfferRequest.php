<?php

namespace App\Http\Requests\Procurement;

class ScoreTenderOfferRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.evaluate'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['technical' => ['required', 'integer', 'between:0,100'], 'delivery' => ['required', 'integer', 'between:0,100'], 'warranty' => ['required', 'integer', 'between:0,100']];
    }
}
