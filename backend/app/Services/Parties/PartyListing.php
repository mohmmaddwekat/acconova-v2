<?php

namespace App\Services\Parties;

use App\Models\Party;
use App\Models\User;
use App\Queries\Parties\PartyIndexQuery;
use App\Services\Finance\FinanceAuthorization;
use App\Tenancy\TenantContext;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The party list and its balance overview, with balances shown only where the viewer may read them.
 */
class PartyListing
{
    private const EMPTY_POSITION = ['customer_position' => 0.0, 'supplier_position' => 0.0, 'owed_to_us' => 0.0, 'we_owe' => 0.0];

    public function __construct(
        private PartyIndexQuery $index,
        private PartyBalanceSummary $balances,
        private PartyBalanceOverview $overview,
        private TenantContext $tenant,
    ) {}

    /**
     * A page of parties, each carrying a balance summary when the viewer may see it.
     *
     * @param  array<string, mixed>  $filters  validated list filters
     * @return LengthAwarePaginator<int, Party>
     */
    public function page(User $user, array $filters): LengthAwarePaginator
    {
        [$canSales, $canPurchases, $canCash] = $this->permissions($user);

        if (! empty($filters['balance'])) {
            $filters['party_ids'] = $this->overview->matchingIds($filters['balance'], $canSales, $canPurchases, $canCash);
        }

        $parties = $this->index->execute($filters);
        $collection = $parties->getCollection();
        $balances = $this->balances->forParties($collection, $canSales, $canPurchases, $canCash);
        $aging = $this->overview->aging($balances, $canSales, $canPurchases);
        $currency = $this->currency();

        $collection->each(function (Party $party) use ($balances, $aging, $currency, $canSales, $canPurchases, $canCash): void {
            $roles = $party->roles->pluck('role')->map(fn ($role): string => $role instanceof \BackedEnum ? (string) $role->value : (string) $role)->all();

            if (! PartyBalanceOverview::canSeeBalance($roles, $canSales, $canPurchases, $canCash)) {
                $party->setAttribute('balance_summary', null);

                return;
            }

            $summary = $balances[$party->id] ?? self::EMPTY_POSITION;

            $party->setAttribute('balance_summary', [
                'customer_position' => $this->money($summary['customer_position']),
                'supplier_position' => $this->money($summary['supplier_position']),
                'owed_to_us' => $this->money($summary['owed_to_us']),
                'we_owe' => $this->money($summary['we_owe']),
                'currency' => $currency,
                'aging' => $aging[$party->id] ?? null,
            ]);
        });

        return $parties->setCollection($collection);
    }

    /**
     * Workspace-wide balance totals and tab counts.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user): array
    {
        [$canSales, $canPurchases, $canCash] = $this->permissions($user);

        return [
            ...$this->overview->overview($canSales, $canPurchases, $canCash),
            'balances_visible' => $canCash && ($canSales || $canPurchases),
            'currency' => $this->currency(),
            'aging_days' => [
                'current' => PartyBalanceOverview::BUCKET_CURRENT_DAYS,
                'late' => PartyBalanceOverview::BUCKET_LATE_DAYS,
            ],
        ];
    }

    /**
     * Which finance areas the viewer may read balances from: sales, purchases, cash.
     *
     * @return array{0: bool, 1: bool, 2: bool}
     */
    private function permissions(User $user): array
    {
        return [
            FinanceAuthorization::allows($user, 'finance.sales.view'),
            FinanceAuthorization::allows($user, 'finance.purchases.view'),
            FinanceAuthorization::allows($user, 'finance.cash.view'),
        ];
    }

    private function currency(): string
    {
        return strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 4, '.', '');
    }
}
