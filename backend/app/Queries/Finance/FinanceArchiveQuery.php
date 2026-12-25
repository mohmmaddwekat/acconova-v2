<?php

namespace App\Queries\Finance;

use App\Models\PartyAdjustment;
use App\Services\Finance\FinanceArchiveService;
use Illuminate\Support\Collection;

class FinanceArchiveQuery
{
    public function __construct(private FinanceArchiveService $archive) {}

    /**
     * The archive limited to what a viewer may see: invoices by kind, adjustments by side and movements by cash access.
     *
     * @return array{documents: list<array<string, mixed>>, movements: list<array<string, mixed>>, adjustments: list<array<string, mixed>>}
     */
    public function visibleTo(bool $canSales, bool $canPurchases, bool $canCash): array
    {
        return [
            'documents' => array_values(array_filter(
                $this->archive->documents(),
                fn (array $row): bool => $row['kind'] === 'sale_invoice' ? $canSales : $canPurchases,
            )),
            'movements' => $canCash ? $this->archive->movements() : [],
            'adjustments' => array_values(array_filter(
                $this->archive->adjustments(),
                fn (array $row): bool => $row['side'] === 'customer' ? $canSales : $canPurchases,
            )),
        ];
    }

    /**
     * The sides (customer or supplier) of the given adjustments.
     *
     * @param  list<int>  $adjustmentIds
     * @return Collection<int, string>
     */
    public function adjustmentSides(array $adjustmentIds): Collection
    {
        return PartyAdjustment::query()->whereIn('id', $adjustmentIds)->distinct()->pluck('side');
    }
}
