<?php

namespace App\Http\Requests\Finance\Document;

use App\Services\Finance\FinanceAuthorization;

class StoreFinanceDocumentRequest extends FinanceDocumentInputRequest
{
    public function authorize(): bool
    {
        return FinanceAuthorization::allows($this->user(), 'finance.sales.manage')
            || FinanceAuthorization::allows($this->user(), 'finance.purchases.manage');
    }
}
