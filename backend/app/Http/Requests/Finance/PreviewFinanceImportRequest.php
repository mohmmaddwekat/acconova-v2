<?php

namespace App\Http\Requests\Finance;

use App\Services\Finance\Import\FinanceImportAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Preview of a finance import file; the type decides the permission needed.
 */
class PreviewFinanceImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['sales_invoices', 'purchase_invoices', 'cash_movements'])],
            'file' => ['required', 'file', 'max:20480', 'mimes:csv,txt,xls,xlsx,json'],
        ];
    }

    protected function passedValidation(): void
    {
        app(FinanceImportAccess::class)->authorizeType($this->user(), $this->validated('type'));
    }
}
