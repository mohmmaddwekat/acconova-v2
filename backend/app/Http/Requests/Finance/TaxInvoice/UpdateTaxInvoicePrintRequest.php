<?php

namespace App\Http\Requests\Finance\TaxInvoice;

use App\Models\TaxInvoicePrint;

/**
 * Editing loads the invoice first, so a missing one is a 404 before validation.
 */
class UpdateTaxInvoicePrintRequest extends TaxInvoicePrintRequest
{
    public function authorize(): bool
    {
        $this->invoice();

        return true;
    }

    public function invoice(): TaxInvoicePrint
    {
        return TaxInvoicePrint::query()->findOrFail((int) $this->route('invoice'));
    }
}
