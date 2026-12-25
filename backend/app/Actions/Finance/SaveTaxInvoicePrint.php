<?php

namespace App\Actions\Finance;

use App\Models\FinancialDocument;
use App\Models\TaxInvoicePrint;
use App\Models\User;
use App\Services\Finance\FinanceNumberService;
use App\Services\Finance\TaxInvoiceLines;

class SaveTaxInvoicePrint
{
    public function __construct(
        private TaxInvoiceLines $invoiceLines,
        private FinanceNumberService $numbers,
    ) {}

    /**
     * Save a tax invoice. Given a sales invoice it copies the customer and lines (name, quantity,
     * unit, price); anything sent explicitly wins, so it can also be written from scratch.
     *
     * @param  array<string, mixed>  $data  validated invoice input
     */
    public function create(?User $user, array $data): TaxInvoicePrint
    {
        $document = isset($data['financial_document_id'])
            ? FinancialDocument::query()->where('kind', 'sale_invoice')->with(['lines', 'party'])->findOrFail($data['financial_document_id'])
            : null;

        $lines = $this->invoiceLines->clean($data['lines'] ?? []);

        if ($lines->isEmpty() && $document) {
            $lines = $document->lines->map(fn ($line): array => [
                'product_name' => (string) $line->description,
                'quantity' => (float) $line->quantity,
                'unit' => (string) $line->unit_snapshot,
                'unit_price' => (float) $line->unit_price,
            ]);
        }

        $customer = trim((string) ($data['customer_name'] ?? '')) ?: (string) ($document?->party?->company_name ?: $document?->party?->name);

        $this->invoiceLines->assertComplete($lines->isEmpty(), $customer);

        return TaxInvoicePrint::query()->create([
            'owner_name' => $data['owner_name'] ?? null,
            'operator_number' => $this->invoiceLines->operatorNumber($data['operator_number'] ?? null),
            'notes' => $data['notes'] ?? null,
            'number' => $this->numbers->next('tax_invoice_print', 'TI'),
            'financial_document_id' => $document?->id,
            'party_id' => $document?->party_id,
            'customer_name' => $customer,
            'issued_on' => $data['issued_on'] ?? now()->toDateString(),
            'lines' => $lines->values()->all(),
            'total' => $this->invoiceLines->total($lines),
            'created_by' => $user?->id,
        ]);
    }

    /**
     * Edit a saved tax invoice; its number and sales-invoice link never change.
     *
     * @param  array<string, mixed>  $data  validated invoice input
     */
    public function update(TaxInvoicePrint $invoice, array $data): TaxInvoicePrint
    {
        $lines = $this->invoiceLines->clean($data['lines'] ?? []);
        $customer = trim((string) ($data['customer_name'] ?? ''));

        $this->invoiceLines->assertComplete($lines->isEmpty(), $customer);

        $invoice->update([
            'owner_name' => $data['owner_name'] ?? null,
            'operator_number' => $this->invoiceLines->operatorNumber($data['operator_number'] ?? null),
            'notes' => $data['notes'] ?? null,
            'customer_name' => $customer,
            'issued_on' => $data['issued_on'] ?? $invoice->issued_on->toDateString(),
            'lines' => $lines->values()->all(),
            'total' => $this->invoiceLines->total($lines),
        ]);

        return $invoice->refresh();
    }
}
