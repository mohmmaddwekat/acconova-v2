<?php

namespace App\Http\Requests\Staff;

use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class ManageDepartmentRequest extends StaffAccessRequest
{
    protected array $anyOf = ['staff.manage'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organization = app(TenantContext::class)->id();
        $unique = Rule::unique('departments', 'name')->where('organization_id', $organization);

        if ($this->route('department') === null) {
            return ['name' => ['required', 'string', 'max:100', $unique]];
        }

        return [
            'name' => ['required', 'string', 'max:100', $unique->ignore($this->route('department'))],
            'manager_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('organization_id', $organization)->where('active', true)],
        ];
    }
}
