<?php

namespace App\Http\Requests\Finance\QuickEntry;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Anyone who can view sales, purchases or cash may see how often parties and products are used.
 */
class QuickEntryUsageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && (FinanceAuthorization::allows($user, 'finance.sales.view')
                || FinanceAuthorization::allows($user, 'finance.purchases.view')
                || FinanceAuthorization::allows($user, 'finance.cash.view'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
