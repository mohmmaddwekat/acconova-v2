<?php

namespace App\Http\Requests\Procurement;

class ConfigureTenderPolicyRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.view', 'finance.tenders.policy'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['publish_required' => ['required', 'boolean'], 'award_required' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:2000']];
    }
}
