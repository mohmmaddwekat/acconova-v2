<?php

namespace App\Http\Requests\Finance\Document;

use App\Services\Finance\FinanceAuthorization;

/**
 * Merging into an existing invoice also needs issue and correction rights.
 */
class MergeSameDayDocumentRequest extends StoreFinanceDocumentRequest
{
    public function authorize(): bool
    {
        return parent::authorize()
            && FinanceAuthorization::allows($this->user(), 'finance.documents.issue')
            && FinanceAuthorization::allows($this->user(), 'finance.documents.correct');
    }
}
