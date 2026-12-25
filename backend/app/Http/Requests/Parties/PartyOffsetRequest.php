<?php

namespace App\Http\Requests\Parties;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Offsets (مقاصة) settle a customer-and-supplier party's open sales invoices against its open purchase invoices,
 * so they need both sales and purchases management.
 */
class PartyOffsetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.sales.manage')
            && FinanceAuthorization::allows($this->user(), 'finance.purchases.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
