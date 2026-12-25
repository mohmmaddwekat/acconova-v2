<?php

namespace App\Http\Requests\Finance\Bank;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for bank reconciliation requests; they need cash view access.
 */
class BankReconciliationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.cash.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
