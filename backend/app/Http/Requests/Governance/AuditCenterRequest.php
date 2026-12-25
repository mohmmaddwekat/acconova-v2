<?php

namespace App\Http\Requests\Governance;

use App\Services\Finance\FinanceAuthorization;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The audit trail. Open to audit center viewers, anyone who can see sales, purchases or cash,
 * and the owner, admins and managers.
 */
class AuditCenterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return WorkspaceFeaturePermissions::allows($user, 'audit.center.view')
            || FinanceAuthorization::allows($user, 'finance.sales.view')
            || FinanceAuthorization::allows($user, 'finance.purchases.view')
            || FinanceAuthorization::allows($user, 'finance.cash.view')
            || in_array(app(TenantContext::class)->role()->value, ['owner', 'admin', 'manager'], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'max:120'],
            'action' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:160'],
        ];
    }
}
