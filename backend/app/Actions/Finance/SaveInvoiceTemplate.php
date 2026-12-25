<?php

namespace App\Actions\Finance;

use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Finance\InvoiceAutomationService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SaveInvoiceTemplate
{
    public function __construct(
        private InvoiceAutomationService $automation,
        private TenantContext $tenant,
    ) {}

    /**
     * Keep an invoice as a reusable template; saving under the same name and kind replaces it.
     */
    public function execute(User $user, FinancialDocument $document, string $name): bool
    {
        return (bool) DB::table('invoice_templates')->updateOrInsert(
            [
                'organization_id' => $this->tenant->id(),
                'name' => trim($name),
                'kind' => $document->kind,
            ],
            [
                'source_document_id' => $document->id,
                'snapshot' => json_encode($this->automation->snapshot($document), JSON_THROW_ON_ERROR),
                'created_by' => $user->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}
