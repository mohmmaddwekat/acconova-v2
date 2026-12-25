<?php

namespace App\Http\Requests\Finance\Supplier;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Viewing and drafting supplier payment plans needs cash and purchases visibility.
 */
class ViewSupplierPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.cash.view')
            && FinanceAuthorization::allows($this->user(), 'finance.purchases.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
