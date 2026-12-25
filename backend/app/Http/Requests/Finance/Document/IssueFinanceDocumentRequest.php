<?php

namespace App\Http\Requests\Finance\Document;

class IssueFinanceDocumentRequest extends ManageFinanceDocumentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['acknowledge_warnings' => ['sometimes', 'boolean']];
    }
}
