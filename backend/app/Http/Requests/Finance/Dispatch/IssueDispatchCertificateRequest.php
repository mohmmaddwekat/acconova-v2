<?php

namespace App\Http\Requests\Finance\Dispatch;

class IssueDispatchCertificateRequest extends DispatchCertificateRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['financial_document_id' => ['nullable', 'integer'], ...parent::rules()];
    }
}
