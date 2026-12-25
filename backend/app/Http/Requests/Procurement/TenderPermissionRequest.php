<?php

namespace App\Http\Requests\Procurement;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A tender action: the signed-in user needs every permission named by the subclass.
 */
class TenderPermissionRequest extends FormRequest
{
    /** @var list<string> */
    protected array $permissions = ['finance.tenders.view'];

    public function authorize(): bool
    {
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
