<?php

namespace App\Http\Requests\Finance;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Anyone with a finance view / review permission may load the shared lookups;
 * FinanceLookupPayload then limits each list to what the user may see.
 */
class FinanceLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return collect([
            'finance.sales.view',
            'finance.purchases.view',
            'finance.cash.view',
            'finance.approvals.review',
            'finance.taxes.view',
        ])->contains(fn (string $permission): bool => FinanceAuthorization::allows($this->user(), $permission));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
