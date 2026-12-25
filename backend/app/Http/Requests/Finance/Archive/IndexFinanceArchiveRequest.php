<?php

namespace App\Http\Requests\Finance\Archive;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The archive of invoices, cash movements and adjustments. Needs view access
 * to sales, purchases or cash; each part is shown only to those who can see it.
 */
class IndexFinanceArchiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->canSales() || $this->canPurchases() || $this->canCash();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function canSales(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.sales.view');
    }

    public function canPurchases(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.purchases.view');
    }

    public function canCash(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.cash.view');
    }

    /**
     * Whether the viewer may delete anything of what is listed.
     *
     * @param  list<array<string, mixed>>  $adjustments  the adjustments the viewer can see
     */
    public function canDelete(array $adjustments): bool
    {
        $user = $this->user();

        return FinanceAuthorization::allows($user, 'finance.documents.correct')
            || FinanceAuthorization::allows($user, 'finance.cash.correct')
            || ($adjustments !== [] && (FinanceAuthorization::allows($user, 'finance.sales.manage') || FinanceAuthorization::allows($user, 'finance.purchases.manage')));
    }
}
