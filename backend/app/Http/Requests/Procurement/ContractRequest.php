<?php

namespace App\Http\Requests\Procurement;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An action on supplier contracts: needs contract view, plus the named extra permission (manage, activate, ...).
 */
class ContractRequest extends FormRequest
{
    /** @var list<string> */
    protected array $permissions = [];

    public function authorize(): bool
    {
        WorkspaceFeaturePermissions::authorize($this->user(), 'finance.contracts.view');

        foreach ($this->permissions as $permission) {
            WorkspaceFeaturePermissions::authorize($this->user(), $permission);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
