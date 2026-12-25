<?php

namespace App\Http\Requests\Finance\Document;

use App\Models\FinancialDocument;
use App\Services\Finance\FinanceDocumentAccess;

/**
 * Editing keeps the invoice's kind; the manage permission for that kind is
 * checked before the input is validated.
 */
class UpdateFinanceDocumentRequest extends FinanceDocumentInputRequest
{
    private ?FinancialDocument $document = null;

    public function authorize(): bool
    {
        $this->document = FinancialDocument::query()->findOrFail($this->route('document'));

        FinanceDocumentAccess::authorizeKind($this->user(), $this->document->kind, true);

        return true;
    }

    public function document(): FinancialDocument
    {
        return $this->document ?? throw new \LogicException('The document has not been authorized yet.');
    }

    protected function kindIsFixed(): bool
    {
        return true;
    }
}
