<?php

namespace App\Http\Requests\Reports;

use App\Services\Finance\FinanceAuthorization;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A report request: the viewer needs every workspace permission and every finance permission the subclass lists.
 */
class ReportRequest extends FormRequest
{
    /** @var list<string> */
    protected array $permissions = ['reports.view'];

    /** @var list<string> checked with FinanceAuthorization (role-based) after the workspace permissions */
    protected array $financePermissions = [];

    public function authorize(): bool
    {
        foreach ($this->permissions as $permission) {
            WorkspaceFeaturePermissions::authorize($this->user(), $permission);
        }

        foreach ($this->financePermissions as $permission) {
            FinanceAuthorization::authorize($this->user(), $permission);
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
