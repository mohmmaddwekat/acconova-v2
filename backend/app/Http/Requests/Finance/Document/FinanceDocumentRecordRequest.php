<?php

namespace App\Http\Requests\Finance\Document;

use App\Models\FinancialDocument;
use App\Services\Finance\FinanceDocumentAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Loads the invoice named in the route and checks the sales or purchases
 * permission for its kind before any input is validated. View access by
 * default; see ManageFinanceDocumentRequest for write access.
 */
class FinanceDocumentRecordRequest extends FormRequest
{
    private ?FinancialDocument $document = null;

    public function authorize(): bool
    {
        $this->document = FinancialDocument::query()->findOrFail($this->route('document'));

        FinanceDocumentAccess::authorizeKind($this->user(), $this->document->kind, $this->managesDocument());
        $this->authorizeExtra($this->document);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function document(): FinancialDocument
    {
        return $this->document ?? throw new \LogicException('The document has not been authorized yet.');
    }

    protected function managesDocument(): bool
    {
        return false;
    }

    /**
     * Extra permissions checked after the kind permission.
     */
    protected function authorizeExtra(FinancialDocument $document): void {}
}
