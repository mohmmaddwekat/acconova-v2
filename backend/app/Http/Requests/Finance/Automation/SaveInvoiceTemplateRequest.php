<?php

namespace App\Http\Requests\Finance\Automation;

use App\Http\Requests\Finance\Document\ManageFinanceDocumentRequest;

class SaveInvoiceTemplateRequest extends ManageFinanceDocumentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120']];
    }
}
