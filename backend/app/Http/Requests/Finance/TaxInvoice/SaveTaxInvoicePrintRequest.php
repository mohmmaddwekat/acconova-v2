<?php

namespace App\Http\Requests\Finance\TaxInvoice;

class SaveTaxInvoicePrintRequest extends TaxInvoicePrintRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['financial_document_id' => ['nullable', 'integer'], ...parent::rules()];
    }
}
