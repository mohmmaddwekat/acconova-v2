<?php

namespace App\Http\Requests\Finance\QuickEntry;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

class PettyItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.cash.pay')
            || FinanceAuthorization::allows($this->user(), 'finance.cash.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
