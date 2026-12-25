<?php

namespace App\Http\Requests\Finance\Document;

use App\Models\FinancialDocument;
use App\Services\Finance\FinanceAuthorization;

class AvailableCreditsRequest extends FinanceDocumentRecordRequest
{
    protected function authorizeExtra(FinancialDocument $document): void
    {
        FinanceAuthorization::authorize($this->user(), 'finance.cash.view');
    }
}
