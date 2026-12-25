<?php

namespace App\Services\Parties\Statement;

use App\Models\Party;
use App\Models\PartyOpeningBalance;
use Carbon\Carbon;

/**
 * Everything one party statement needs to know about who is asking and for
 * which period: visibility per finance area, the date window and the cutoff
 * after which each side's opening balance stops applying.
 */
final class StatementContext
{
    public function __construct(
        public readonly Party $party,
        public readonly bool $canSales,
        public readonly bool $canPurchases,
        public readonly bool $canCash,
        public readonly Carbon $dateFrom,
        public readonly Carbon $dateTo,
        public readonly string $currency,
        public readonly string $scope,
        public readonly ?PartyOpeningBalance $customerOpening,
        public readonly ?PartyOpeningBalance $supplierOpening,
    ) {}

    public function cutoff(string $side): ?Carbon
    {
        $opening = $side === 'customer' ? $this->customerOpening : $this->supplierOpening;

        return $opening?->as_of_date?->copy()->startOfDay();
    }

    public function canSee(string $side): bool
    {
        return $side === 'customer' ? $this->canSales : $this->canPurchases;
    }
}
