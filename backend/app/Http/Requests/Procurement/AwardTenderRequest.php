<?php

namespace App\Http\Requests\Procurement;

class AwardTenderRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.award'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['invitation_id' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:2000']];
    }
}
