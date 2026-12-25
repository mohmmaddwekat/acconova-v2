<?php

namespace App\Http\Requests\Parties;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Viewing the credit policy needs sales visibility.
 */
class CreditRequest extends FormRequest
{
    protected string $permission = 'finance.sales.view';

    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), $this->permission);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
