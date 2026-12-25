<?php

namespace App\Services\Finance;

use Illuminate\Support\Collection;

/**
 * Cleaning and totals of a printed tax invoice's lines. The operator number
 * and completeness rules are shared with dispatch certificates.
 */
class TaxInvoiceLines
{
    public function __construct(private DispatchCertificateLines $shared) {}

    public function operatorNumber(?string $typed): ?string
    {
        return $this->shared->settingsOperatorNumber() ?? $typed;
    }

    public function assertComplete(bool $noLines, string $customer): void
    {
        $this->shared->assertComplete($noLines, $customer);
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
            'unit_price' => (float) $line['unit_price'],
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $lines
     */
    public function total(Collection $lines): string
    {
        return number_format((float) $lines->sum(fn (array $line): float => round($line['quantity'] * $line['unit_price'], 2)), 4, '.', '');
    }
}
