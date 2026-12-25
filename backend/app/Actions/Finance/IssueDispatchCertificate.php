<?php

namespace App\Actions\Finance;

use App\Models\DispatchCertificate;
use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Finance\DispatchCertificateLines;
use App\Services\Finance\FinanceNumberService;

class IssueDispatchCertificate
{
    public function __construct(
        private DispatchCertificateLines $certificateLines,
        private FinanceNumberService $numbers,
    ) {}

    /**
     * Issue a certificate. Given a sales invoice it copies the customer and the lines (name,
     * quantity, unit, no prices); anything sent explicitly wins, so it can also be written from scratch.
     *
     * @param  array<string, mixed>  $data  validated certificate input
     */
    public function execute(?User $user, array $data): DispatchCertificate
    {
        $document = isset($data['financial_document_id'])
            ? FinancialDocument::query()->where('kind', 'sale_invoice')->with(['lines', 'party'])->findOrFail($data['financial_document_id'])
            : null;

        $lines = $this->certificateLines->clean($data['lines'] ?? []);

        if ($lines->isEmpty() && $document) {
            $lines = $document->lines->map(fn ($line): array => [
                'product_name' => (string) $line->description,
                'quantity' => (float) $line->quantity,
                'unit' => (string) $line->unit_snapshot,
                'sold' => null,
                'returned' => null,
            ]);
        }

        $customer = trim((string) ($data['customer_name'] ?? '')) ?: (string) ($document?->party?->company_name ?: $document?->party?->name);

        $this->certificateLines->assertComplete($lines->isEmpty(), $customer);

        return DispatchCertificate::query()->create([
            ...$this->certificateLines->attributes($data),
            'number' => $this->numbers->next('dispatch_certificate', 'DC'),
            'financial_document_id' => $document?->id,
            'party_id' => $document?->party_id,
            'customer_name' => $customer,
            'issued_on' => $data['issued_on'] ?? now()->toDateString(),
            'lines' => $lines->values()->all(),
            'created_by' => $user?->id,
        ]);
    }
}
