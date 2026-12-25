<?php

namespace App\Http\Requests\Finance\Petty;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for petty expense requests; viewing needs cash view access.
 */
class PettyExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), $this->permission());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    protected function permission(): string
    {
        return 'finance.cash.view';
    }
}
