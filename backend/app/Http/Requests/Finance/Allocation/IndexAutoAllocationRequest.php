<?php

namespace App\Http\Requests\Finance\Allocation;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAutoAllocationRequest extends FormRequest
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
        return ['kind' => ['nullable', Rule::in(['sale', 'purchase'])]];
    }

    protected function permission(): string
    {
        return 'finance.cash.view';
    }
}
