<?php

namespace App\Http\Requests\Finance\Document;

use App\Models\FinancialDocument;
use App\Services\Finance\FinanceAuthorization;

class ApplyCreditRequest extends ManageFinanceDocumentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'movement_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ];
    }

    protected function authorizeExtra(FinancialDocument $document): void
    {
        FinanceAuthorization::authorize($this->user(), $document->isSale() ? 'finance.cash.receive' : 'finance.cash.pay');
    }
}
