<?php

namespace App\Services\Finance;

use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Cleaning and completeness rules for a dispatch certificate's content.
 */
class DispatchCertificateLines
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The licensed operator number set once in the finance settings; it wins over anything typed on a document.
     */
    public function settingsOperatorNumber(): ?string
    {
        $number = trim((string) ($this->tenant->organization()->preferences['licensed_operator_number'] ?? ''));

        return $number === '' ? null : $number;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return Collection<int, array<string, mixed>>
     */
    public function clean(array $lines): Collection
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
    public function attributes(array $data): array
    {
        return [
            'owner_name' => $data['owner_name'] ?? null,
            'operator_number' => $this->settingsOperatorNumber() ?? ($data['operator_number'] ?? null),
            'issued_time' => $data['issued_time'] ?? null,
            'vehicle_number' => $data['vehicle_number'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * A certificate needs at least one line and a customer.
     *
     * @throws ValidationException
     */
    public function assertComplete(bool $noLines, string $customer): void
    {
        if ($noLines || $customer === '') {
            $field = $noLines ? 'lines' : 'customer_name';

            throw ValidationException::withMessages([
                $field => [__('validation.required', ['attribute' => $field])],
            ]);
        }
    }
}
