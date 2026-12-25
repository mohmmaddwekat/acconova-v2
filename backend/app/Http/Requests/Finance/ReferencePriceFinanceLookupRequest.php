<?php

namespace App\Http\Requests\Finance;

use App\Services\Finance\FinanceDocumentAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validated input for FinanceLookupController::referencePrice. The sales or
 * purchases view permission for the invoice kind is checked once the input is valid.
 */
class ReferencePriceFinanceLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function passedValidation(): void
    {
        FinanceDocumentAccess::authorizeKind($this->user(), $this->validated('kind'), false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'party_id' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
            'kind' => ['required', 'in:sale_invoice,purchase_invoice'],
        ];
    }
}
