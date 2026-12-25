<?php

namespace App\Http\Requests\Finance\Automation;

use App\Queries\Finance\InvoiceAutomationQuery;
use App\Services\Finance\FinanceDocumentAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Loads the saved invoice template named in the route and checks the manage
 * permission of its invoice kind (404 first, then 403).
 */
class InvoiceTemplateRequest extends FormRequest
{
    private ?object $template = null;

    public function authorize(): bool
    {
        $this->template = app(InvoiceAutomationQuery::class)->template((int) $this->route('template'));

        FinanceDocumentAccess::authorizeKind($this->user(), (string) $this->template->kind, true);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function template(): object
    {
        return $this->template ?? throw new \LogicException('The template has not been authorized yet.');
    }
}
