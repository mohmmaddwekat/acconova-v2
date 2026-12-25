<?php

namespace App\Http\Requests\Finance\Tax;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

class ViewTaxesRequest extends FormRequest
{
    public function authorize(): bool
    {
        FinanceAuthorization::authorize($this->user(), $this->permission());

        return true;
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
        return 'finance.taxes.view';
    }
}
