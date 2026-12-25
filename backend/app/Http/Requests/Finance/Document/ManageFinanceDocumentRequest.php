<?php

namespace App\Http\Requests\Finance\Document;

class ManageFinanceDocumentRequest extends FinanceDocumentRecordRequest
{
    protected function managesDocument(): bool
    {
        return true;
    }
}
