<?php

namespace App\Http\Requests\Procurement;

use App\Services\Procurement\Tenders\TenderDocuments;

/**
 * Upload a PDF to a draft tender: permissions first, then the tender must exist, then the file is checked.
 */
class StoreTenderDocumentRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.view', 'finance.tenders.manage'];

    public function authorize(): bool
    {
        parent::authorize();
        abort_unless(app(TenderDocuments::class)->exists((int) $this->route('tender')), 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimetypes:application/pdf', 'max:5120'], 'visibility' => ['required', 'in:internal,suppliers']];
    }
}
