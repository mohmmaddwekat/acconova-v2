<?php

namespace App\Http\Requests\Documents;

use App\Models\FinancialDocument;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Loads the invoice and checks the finance permission for its kind (sales or
 * purchases) before any input is validated. View access by default.
 */
class DocumentFulfillmentRequest extends FormRequest
{
    private ?FinancialDocument $document = null;

    public function authorize(): bool
    {
        $document = FinancialDocument::query()
            ->with('lines')
            ->findOrFail($this->route('document'));

        FinanceAuthorization::authorize(
            $this->user(),
            $document->isSale()
                ? ($this->managesDocument() ? 'finance.sales.manage' : 'finance.sales.view')
                : ($this->managesDocument() ? 'finance.purchases.manage' : 'finance.purchases.view'),
        );

        $this->document = $document;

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
}
