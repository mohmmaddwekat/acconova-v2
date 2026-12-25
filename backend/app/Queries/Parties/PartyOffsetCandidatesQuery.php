<?php

namespace App\Queries\Parties;

use App\Models\FinancialDocument;
use App\Models\Party;
use App\Services\Parties\PartyOffsetService;
use Illuminate\Support\Collection;

class PartyOffsetCandidatesQuery
{
    public function __construct(private PartyOffsetService $offsets) {}

    /**
     * Parties that are both customer and supplier with open sales and purchase invoices and something left to offset (up to 500).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function list(): Collection
    {
        $openInvoices = fn (string $kind) => FinancialDocument::query()->where('kind', $kind)->whereIn('status', ['issued', 'partially_paid'])->where('balance_due', '>', 0)->select('party_id');

        return Party::query()
            ->whereHas('roles', fn ($query) => $query->where('role', 'customer'))
            ->whereHas('roles', fn ($query) => $query->where('role', 'supplier'))
            ->whereIn('id', $openInvoices('sale_invoice'))
            ->whereIn('id', $openInvoices('purchase_invoice'))
            ->orderBy('name')->limit(500)->get()
            ->map(function (Party $party): array {
                $plan = $this->offsets->plan($party);

                return [
                    'party_id' => $party->id,
                    'name' => $party->name,
                    'sales_open' => $plan['sales_open'],
                    'purchases_open' => $plan['purchases_open'],
                    'available' => $plan['available'],
                ];
            })
            ->filter(fn (array $row): bool => $row['available'] > 0)->values();
    }
}
