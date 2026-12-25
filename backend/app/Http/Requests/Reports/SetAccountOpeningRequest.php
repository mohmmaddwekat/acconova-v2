<?php

namespace App\Http\Requests\Reports;

use App\Services\Finance\AccountOpeningService;
use App\Tenancy\TenantContext;

/**
 * Only an owner or an admin may enter the opening balances.
 */
class SetAccountOpeningRequest extends ReportRequest
{
    protected array $permissions = ['reports.view', 'reports.ledger_activity.view'];

    public function authorize(): bool
    {
        parent::authorize();
        abort_unless(self::canManage(), 403);

        return true;
    }

    public static function canManage(): bool
    {
        return in_array(app(TenantContext::class)->role()->value, ['owner', 'admin'], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['date' => ['required', 'date_format:Y-m-d']];
        foreach (AccountOpeningService::ACCOUNTS as $account) {
            $rules['balances.'.$account] = ['nullable', 'numeric', 'min:0', 'max:999999999999'];
        }

        return $rules;
    }
}
