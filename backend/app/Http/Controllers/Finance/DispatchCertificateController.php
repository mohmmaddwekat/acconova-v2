<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\DispatchCertificate;
use App\Models\FinancialDocument;
use App\Services\Finance\FinanceNumberService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class DispatchCertificateController extends Controller
{
    /** The latest certificates, newest first. */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => DispatchCertificate::query()->latest('id')->limit(200)->get()->map(fn (DispatchCertificate $certificate): array => $this->payload($certificate))->all(),
            'meta' => ['operator_number' => $this->settingsOperatorNumber()],
        ]);
    }

    /**
     * Issue a certificate. Given a sales invoice it copies the customer and the lines (name, quantity, unit, no
     * prices); anything sent explicitly wins, so it can also be written from scratch.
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
                'sold' => null,
                'returned' => null,
            ]);
        }

        $customer = trim((string) ($data['customer_name'] ?? '')) ?: (string) ($document?->party?->company_name ?: $document?->party?->name);

        $this->assertComplete($lines->isEmpty(), $customer);

        $certificate = DispatchCertificate::query()->create([
            ...$this->attributes($data),
            'number' => $numbers->next('dispatch_certificate', 'DC'),
            'financial_document_id' => $document?->id,
            'party_id' => $document?->party_id,
            'customer_name' => $customer,
            'issued_on' => $data['issued_on'] ?? now()->toDateString(),
            'lines' => $lines->values()->all(),
            'created_by' => $request->user()?->id,
        ]);

        return response()->json(['data' => $this->payload($certificate)], 201);
    }

    /** Edit a saved certificate; its number and invoice link never change. */
    public function update(Request $request, int $certificate): JsonResponse
    {
        $record = DispatchCertificate::query()->findOrFail($certificate);
        $data = $request->validate($this->rules());
        $lines = $this->cleanLines($data['lines'] ?? []);
        $customer = trim((string) ($data['customer_name'] ?? ''));

        $this->assertComplete($lines->isEmpty(), $customer);

        $record->update([
            ...$this->attributes($data),
            'customer_name' => $customer,
            'issued_on' => $data['issued_on'] ?? $record->issued_on->toDateString(),
            'lines' => $lines->values()->all(),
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
            'issued_time' => ['nullable', 'date_format:H:i'],
            'vehicle_number' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.product_name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit' => ['nullable', 'string', 'max:40'],
            'lines.*.sold' => ['nullable', 'numeric', 'gte:0', 'max:999999999'],
            'lines.*.returned' => ['nullable', 'numeric', 'gte:0', 'max:999999999'],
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
            'sold' => isset($line['sold']) ? (float) $line['sold'] : null,
            'returned' => isset($line['returned']) ? (float) $line['returned'] : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'owner_name' => $data['owner_name'] ?? null,
            'operator_number' => $this->settingsOperatorNumber() ?? ($data['operator_number'] ?? null),
            'issued_time' => $data['issued_time'] ?? null,
            'vehicle_number' => $data['vehicle_number'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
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
    private function payload(DispatchCertificate $certificate): array
    {
        return [
            'id' => $certificate->id,
            'number' => $certificate->number,
            'financial_document_id' => $certificate->financial_document_id,
            'customer_name' => $certificate->customer_name,
            'owner_name' => $certificate->owner_name,
            'operator_number' => $certificate->operator_number,
            'issued_on' => $certificate->issued_on->toDateString(),
            'issued_time' => $certificate->issued_time,
            'vehicle_number' => $certificate->vehicle_number,
            'lines' => $certificate->lines,
            'notes' => $certificate->notes,
        ];
    }
}
