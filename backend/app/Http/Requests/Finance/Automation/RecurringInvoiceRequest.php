<?php

namespace App\Http\Requests\Finance\Automation;

use App\Queries\Finance\InvoiceAutomationQuery;
use App\Services\Finance\FinanceDocumentAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Loads the recurring invoice profile named in the route and checks the manage
 * permission of its invoice kind (404 first, then 403).
 */
class RecurringInvoiceRequest extends FormRequest
{
    private ?object $profile = null;

    public function authorize(): bool
    {
        $this->profile = app(InvoiceAutomationQuery::class)->profile((int) $this->route('profile'));

        FinanceDocumentAccess::authorizeKind($this->user(), (string) $this->profile->kind, true);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function profile(): object
    {
        return $this->profile ?? throw new \LogicException('The profile has not been authorized yet.');
    }
}
