<?php

namespace App\Http\Requests\Finance\Document;

use App\Models\FinancialDocument;
use App\Services\Finance\FinanceAuthorization;

/**
 * Starting a correction or voiding an invoice needs correction rights and a reason.
 */
class CorrectFinanceDocumentRequest extends ManageFinanceDocumentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:1000']];
    }

    protected function authorizeExtra(FinancialDocument $document): void
    {
        FinanceAuthorization::authorize($this->user(), 'finance.documents.correct');
    }
}
