<?php

namespace App\Http\Requests\Finance\Tax;

class ManageTaxesRequest extends ViewTaxesRequest
{
    protected function permission(): string
    {
        return 'finance.taxes.manage';
    }
}
