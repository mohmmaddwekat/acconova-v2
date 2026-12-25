<?php

namespace App\Actions\Finance;

use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Finance\InvoiceAutomationService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SaveRecurringInvoice
{
    public function __construct(
        private InvoiceAutomationService $automation,
        private TenantContext $tenant,
    ) {}

    /**
     * Repeat an invoice on a schedule.
     *
     * @param  array<string, mixed>  $data  validated name, frequency, interval, next_run_on and ends_on
     * @return int the new profile id
     */
    public function execute(User $user, FinancialDocument $document, array $data): int
    {
        return DB::table('recurring_invoice_profiles')->insertGetId([
            'organization_id' => $this->tenant->id(),
            'name' => trim($data['name']),
            'kind' => $document->kind,
            'source_document_id' => $document->id,
            'snapshot' => json_encode($this->automation->snapshot($document), JSON_THROW_ON_ERROR),
            'frequency' => $data['frequency'],
            'interval' => (int) ($data['interval'] ?? 1),
            'next_run_on' => $data['next_run_on'],
            'ends_on' => $data['ends_on'] ?? null,
            'active' => true,
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
