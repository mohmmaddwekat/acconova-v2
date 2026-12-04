<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinancialDocument;
use App\Models\TaxInvoicePrint;
use App\Services\Finance\FinanceNumberService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TaxInvoicePrintController extends Controller
{
    /** The latest saved tax invoices, newest first. */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => TaxInvoicePrint::query()->latest('id')->limit(200)->get()->map(fn (TaxInvoicePrint $invoice): array => $this->payload($invoice))->all(),
            'meta' => ['operator_number' => $this->settingsOperatorNumber()],
        ]);
    }

    /**
     * Save a tax invoice. Given a sales invoice it copies the customer and lines (name, quantity,
     * unit, price); anything sent explicitly wins, so it can also be written from scratch.
     */
    public function store(Request $request, FinanceNumberService $numbers): JsonResponse
    {
        $data = $request->validate([
            'financial_document_id' => ['nullable', 'integer'],
            ...$this->rules(),
        ]);

        $document = isset($data['financial_document_id'])
            ? FinancialDocument::query()->where('kind', 'sale_invoice')->with(['lines', 'party'])->findOrFail($data['financial_document_id'])
            : null;

        $lines = $this->cleanLines($data['lines'] ?? []);

        if ($lines->isEmpty() && $document) {
            $lines = $document->lines->map(fn ($line): array => [
                'product_name' => (string) $line->description,
                'quantity' => (float) $line->quantity,
                'unit' => (string) $line->unit_snapshot,
                'unit_price' => (float) $line->unit_price,
            ]);
        }

        $customer = trim((string) ($data['customer_name'] ?? '')) ?: (string) ($document?->party?->company_name ?: $document?->party?->name);

        $this->assertComplete($lines->isEmpty(), $customer);

        $invoice = TaxInvoicePrint::query()->create([
            'owner_name' => $data['owner_name'] ?? null,
            'operator_number' => $this->settingsOperatorNumber() ?? ($data['operator_number'] ?? null),
            'notes' => $data['notes'] ?? null,
            'number' => $numbers->next('tax_invoice_print', 'TI'),
            'financial_document_id' => $document?->id,
            'party_id' => $document?->party_id,
            'customer_name' => $customer,
            'issued_on' => $data['issued_on'] ?? now()->toDateString(),
            'lines' => $lines->values()->all(),
            'total' => $this->total($lines),
            'created_by' => $request->user()?->id,
        ]);

        return response()->json(['data' => $this->payload($invoice)], 201);
    }

    /** Edit a saved tax invoice; its number and sales-invoice link never change. */
    public function update(Request $request, int $invoice): JsonResponse
    {
        $record = TaxInvoicePrint::query()->findOrFail($invoice);
        $data = $request->validate($this->rules());
        $lines = $this->cleanLines($data['lines'] ?? []);
        $customer = trim((string) ($data['customer_name'] ?? ''));

        $this->assertComplete($lines->isEmpty(), $customer);

        $record->update([
            'owner_name' => $data['owner_name'] ?? null,
            'operator_number' => $this->settingsOperatorNumber() ?? ($data['operator_number'] ?? null),
            'notes' => $data['notes'] ?? null,
            'customer_name' => $customer,
            'issued_on' => $data['issued_on'] ?? $record->issued_on->toDateString(),
            'lines' => $lines->values()->all(),
            'total' => $this->total($lines),
        ]);

        return response()->json(['data' => $this->payload($record->refresh())]);
    }

    /** The licensed operator number set once in the finance settings; it wins over anything typed on a document. */
    private function settingsOperatorNumber(): ?string
    {
        $number = trim((string) (app(TenantContext::class)->organization()->preferences['licensed_operator_number'] ?? ''));

        return $number === '' ? null : $number;
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'customer_name' => ['nullable', 'string', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'operator_number' => ['nullable', 'string', 'max:60'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.product_name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit' => ['nullable', 'string', 'max:40'],
            'lines.*.unit_price' => ['required', 'numeric', 'gte:0', 'max:999999999'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return Collection<int, array<string, mixed>>
     */
    private function cleanLines(array $lines): Collection
    {
        return collect($lines)->map(fn (array $line): array => [
            'product_name' => $line['product_name'],
            'quantity' => (float) $line['quantity'],
            'unit' => (string) ($line['unit'] ?? ''),
            'unit_price' => (float) $line['unit_price'],
        ]);
    }

    /** @param  Collection<int, array<string, mixed>>  $lines */
    private function total(Collection $lines): string
    {
        return number_format((float) $lines->sum(fn (array $line): float => round($line['quantity'] * $line['unit_price'], 2)), 4, '.', '');
    }

    private function assertComplete(bool $noLines, string $customer): void
    {
        if ($noLines || $customer === '') {
            $field = $noLines ? 'lines' : 'customer_name';

            throw ValidationException::withMessages([
                $field => [__('validation.required', ['attribute' => $field])],
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function payload(TaxInvoicePrint $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'financial_document_id' => $invoice->financial_document_id,
            'customer_name' => $invoice->customer_name,
            'owner_name' => $invoice->owner_name,
            'operator_number' => $invoice->operator_number,
            'issued_on' => $invoice->issued_on->toDateString(),
            'lines' => $invoice->lines,
            'total' => (string) $invoice->total,
            'notes' => $invoice->notes,
        ];
    }
}
