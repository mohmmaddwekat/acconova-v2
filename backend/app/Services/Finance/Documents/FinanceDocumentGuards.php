<?php

namespace App\Services\Finance\Documents;

use App\Exceptions\SafeValidationException;
use App\Models\Department;
use App\Models\FinancialDocument;
use App\Models\Party;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rules a finance document must satisfy before it is saved or issued.
 */
class FinanceDocumentGuards
{
    /**
     * One issued invoice per party per day and kind. Unfinished drafts do not count,
     * and a correction may share the date of the invoice it replaces.
     */
    public function assertNoSameDayInvoice(
        string $kind,
        int $partyId,
        string $issueDate,
        ?FinancialDocument $self = null,
    ): void {
        $existing = FinancialDocument::query()
            ->where('kind', $kind)
            ->where('party_id', $partyId)
            ->whereDate('issue_date', substr($issueDate, 0, 10))
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid'])
            ->when($self, function ($query) use ($self): void {
                $query
                    ->where('id', '!=', $self->id)
                    ->where(fn ($chain) => $chain->whereNull('corrected_from_id')->orWhere('corrected_from_id', '!=', $self->id));

                if ($self->corrected_from_id) {
                    $query->where('id', '!=', $self->corrected_from_id);
                }
            })
            ->first(['id', 'number', 'status']);

        if ($existing) {
            throw SafeValidationException::forField('issue_date', 'same_day_invoice');
        }
    }

    public function assertHeaderReferences(array $data): void
    {
        if ($data['warehouse_id'] ?? null) {
            Warehouse::query()
                ->findOrFail((int) $data['warehouse_id']);
        }

        if ($data['department_id'] ?? null) {
            Department::query()
                ->findOrFail((int) $data['department_id']);
        }
    }

    public function assertPartyRole(int $partyId, string $kind): void
    {
        $required = $kind === 'sale_invoice' ? 'customer' : 'supplier';

        $valid = Party::query()
            ->whereKey($partyId)
            ->usableForNewBusiness()
            ->whereHas('roles', fn ($query) => $query->where('role', $required))
            ->exists();

        if (! $valid) {
            throw ValidationException::withMessages([
                'party_id' => ["The selected party must have the {$required} role."],
            ]);
        }
    }

    public function recordExchangeRateHistory(
        FinancialDocument $document,
        int $actorId,
        string $source,
    ): void {
        $organization = app(
            TenantContext::class,
        )->organization();

        DB::table('exchange_rate_history')->insert([
            'organization_id' => $organization->id,
            'financial_document_id' => $document->id,
            'base_currency' => strtoupper(
                (string) (
                    $organization
                        ->preferences['currency']
                    ?? 'ILS'
                ),
            ),
            'currency' => strtoupper(
                (string) $document->currency,
            ),
            'exchange_rate' => $document->exchange_rate
                ?: 1,
            'source' => $source,
            'changed_by' => $actorId,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
