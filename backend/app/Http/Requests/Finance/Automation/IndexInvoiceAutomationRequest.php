<?php

namespace App\Http\Requests\Finance\Automation;

use App\Services\Finance\FinanceDocumentAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Optionally narrows the automation list to one invoice kind; that kind's view permission is then required.
 */
class IndexInvoiceAutomationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function passedValidation(): void
    {
        if ($this->validated('kind')) {
            FinanceDocumentAccess::authorizeKind($this->user(), $this->validated('kind'), false);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['kind' => ['nullable', Rule::in(['sale_invoice', 'purchase_invoice'])]];
    }
}
