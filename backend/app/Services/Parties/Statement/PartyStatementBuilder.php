<?php

namespace App\Services\Parties\Statement;

use App\Models\Party;
use App\Models\PartyOpeningBalance;
use App\Models\PartySettlement;
use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds the full account statement of one party: lines with a running
 * balance, per-side summaries, positions, aging and the viewer's permissions.
 */
final class PartyStatementBuilder
{
    public function __construct(
        private readonly PartyStatementEntryCollector $collector,
        private readonly PartyStatementEntries $entries,
        private readonly PartyAccountSummaries $summaries,
    ) {}

    /**
     * @param  array{scope?: string, date_from?: string, date_to?: string}  $filters
     * @return array<string, mixed>
     */
    public function build(Party $party, User $viewer, array $filters): array
    {
        $roles = $this->roleNames($party);
        $context = $this->makeContext($party, $viewer, $filters, $roles);
        $entries = $this->collector->collect($context);

        $customerPosition = $this->entries->positionAt($entries->where('side', 'customer'), $context->dateTo, 'customer');
        $supplierPosition = $this->entries->positionAt($entries->where('side', 'supplier'), $context->dateTo, 'supplier');

        $selected = $entries->filter(fn (array $entry): bool => $context->scope === 'all' || $entry['side'] === $context->scope);
        $openingBalance = $this->openingBalance($selected, $context);
        $periodRows = $this->periodRows($selected, $context);
        $rows = $this->rowsWithRunningBalance($periodRows, $openingBalance, $context->scope, $closingBalance);
        $agingAsOf = now()->endOfDay();

        return [
            'party' => $this->partyPayload($party, $roles),
            'scope' => $context->scope,
            'currency' => $context->currency,
            'period' => [
                'date_from' => $context->dateFrom->toDateString(),
                'date_to' => $context->dateTo->toDateString(),
            ],
            'summary' => [
                'opening_balance' => $this->money($openingBalance),
                'invoice_total' => $this->money($this->amountSum($periodRows->where('type', 'invoice'))),
                'cash_total' => $this->money($this->amountSum($periodRows->where('type', 'cash')->where('status', '!=', 'bounced'))),
                'closing_balance' => $this->money($closingBalance),
                'transaction_count' => $rows->count(),
            ],
            'positions' => $this->positions($context, $customerPosition, $supplierPosition),
            'sides' => $this->sideSummaries($entries, $context),
            'reconciliation' => $this->reconciliation($party, $customerPosition, $supplierPosition),
            'opening_balances' => [
                'customer' => $this->summaries->openingPayload($context->customerOpening),
                'supplier' => $this->summaries->openingPayload($context->supplierOpening),
            ],
            'rollups' => $this->summaries->rollups($party),
            // Aging uses today's open balances; the statement may be filtered to
            // a past period, but balance_due must not pose as a historical snapshot.
            'aging' => $this->summaries->aging($party->id, $context->scope, $context->canSales, $context->canPurchases, $agingAsOf),
            'aging_as_of' => $agingAsOf->toDateString(),
            'aging_breakdown' => [
                'customer' => $this->summaries->aging($party->id, 'customer', $context->canSales, false, $agingAsOf),
                'supplier' => $this->summaries->aging($party->id, 'supplier', false, $context->canPurchases, $agingAsOf),
            ],
            'transactions' => $this->entries->withCarriedForward($rows, (float) $openingBalance, $context->dateFrom, $context->scope, $context->currency),
            'permissions' => $this->permissions($viewer, $party, $context),
        ];
    }

    /**
     * @return list<string>
     */
    private function roleNames(Party $party): array
    {
        return $party->roles
            ->pluck('role')
            ->map(fn ($role): string => $role instanceof \BackedEnum ? (string) $role->value : (string) $role)
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $roles
     * @param  array{scope?: string, date_from?: string, date_to?: string}  $filters
     */
    private function makeContext(Party $party, User $viewer, array $filters, array $roles): StatementContext
    {
        $openingRows = PartyOpeningBalance::query()->where('party_id', $party->id)->get()->keyBy('side');
        $preferences = app(TenantContext::class)->organization()->preferences ?? [];

        return new StatementContext(
            party: $party,
            canSales: FinanceAuthorization::allows($viewer, 'finance.sales.view'),
            canPurchases: FinanceAuthorization::allows($viewer, 'finance.purchases.view'),
            canCash: FinanceAuthorization::allows($viewer, 'finance.cash.view'),
            dateFrom: isset($filters['date_from']) ? Carbon::parse($filters['date_from'])->startOfDay() : now()->startOfYear(),
            dateTo: isset($filters['date_to']) ? Carbon::parse($filters['date_to'])->endOfDay() : now()->endOfDay(),
            currency: strtoupper((string) ($preferences['currency'] ?? 'ILS')),
            scope: (string) ($filters['scope'] ?? $this->defaultScope($roles)),
            customerOpening: $openingRows->get('customer'),
            supplierOpening: $openingRows->get('supplier'),
        );
    }

    /**
     * @param  list<string>  $roles
     */
    private function defaultScope(array $roles): string
    {
        $isCustomer = in_array('customer', $roles, true);
        $isSupplier = in_array('supplier', $roles, true);

        if ($isCustomer && $isSupplier) {
            return 'all';
        }

        return $isSupplier ? 'supplier' : 'customer';
    }

    /**
     * Balance carried into the period: everything dated before it, where an
     * opening balance dated exactly on the start still counts as carried in.
     *
     * @param  Collection<int, array<string, mixed>>  $selected
     */
    private function openingBalance(Collection $selected, StatementContext $context): float
    {
        return $selected
            ->filter(fn (array $entry): bool => $this->isBeforePeriod($entry, $context->dateFrom))
            ->sum(fn (array $entry): float => $this->entries->scopeEffect($entry, $context->scope));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function isBeforePeriod(array $entry, Carbon $dateFrom): bool
    {
        $date = Carbon::parse($entry['date']);

        return $entry['type'] === 'opening_balance' ? $date->lte($dateFrom) : $date->lt($dateFrom);
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function isInPeriod(array $entry, StatementContext $context): bool
    {
        $date = Carbon::parse($entry['date']);

        if ($entry['type'] === 'opening_balance' && $date->lte($context->dateFrom)) {
            return false;
        }

        return $date->gte($context->dateFrom) && $date->lte($context->dateTo);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $selected
     * @return Collection<int, array<string, mixed>>
     */
    private function periodRows(Collection $selected, StatementContext $context): Collection
    {
        $rows = $selected->filter(fn (array $entry): bool => $this->isInPeriod($entry, $context))->values();

        return $context->scope === 'all' ? $this->entries->collapseOffsetRows($rows) : $rows;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $periodRows
     * @return Collection<int, array<string, mixed>>
     */
    private function rowsWithRunningBalance(Collection $periodRows, float $openingBalance, string $scope, ?float &$closingBalance): Collection
    {
        $running = $openingBalance;

        $rows = $periodRows->map(function (array $entry) use (&$running, $scope): array {
            $effect = $this->entries->scopeEffect($entry, $scope);
            $running += $effect;

            return [
                ...$entry,
                'debit' => $this->money(max($effect, 0)),
                'credit' => $this->money(max(-$effect, 0)),
                'balance' => $this->money($running),
            ];
        })->values();

        $closingBalance = $running;

        return $rows;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function amountSum(Collection $rows): float
    {
        return (float) $rows->sum(fn (array $entry): float => (float) $entry['amount']);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return array<string, array<string, string>>
     */
    private function sideSummaries(Collection $entries, StatementContext $context): array
    {
        $sides = [];

        foreach (['customer', 'supplier'] as $side) {
            $sides[$side] = $this->sideSummary($entries->where('side', $side), $side, $context);
        }

        return $sides;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $own
     * @return array<string, string>
     */
    private function sideSummary(Collection $own, string $side, StatementContext $context): array
    {
        $effect = fn (array $entry): float => $this->entries->scopeEffect($entry, $side);
        $sum = fn ($rows): float => (float) $rows->sum($effect);

        $opening = $sum($own->filter(fn (array $entry): bool => $this->isBeforePeriod($entry, $context->dateFrom)));
        $period = $own->filter(fn (array $entry): bool => $this->isInPeriod($entry, $context));
        $invoices = $sum($period->where('type', 'invoice'));
        $payments = $sum($period->where('type', 'cash')->where('status', '!=', 'bounced'));
        $settlements = $sum($period->where('type', 'settlement'));
        $closing = $this->entries->positionAt($own, $context->dateTo, $side);

        return array_map(fn (float $value): string => $this->money($value), [
            'opening' => $opening,
            'invoices' => $invoices,
            'payments' => $payments,
            'settlements' => $settlements,
            'other' => $closing - $opening - $invoices - $payments - $settlements,
            'closing' => $closing,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function positions(StatementContext $context, float $customerPosition, float $supplierPosition): array
    {
        $partyId = $context->party->id;

        return [
            'customer' => $this->money($customerPosition),
            'supplier' => $this->money($supplierPosition),
            'net' => $this->money($customerPosition - $supplierPosition),
            'customer_advance' => $this->money($this->summaries->availableAdvance($partyId, 'customer', $context->dateTo, $context->cutoff('customer'))),
            'supplier_advance' => $this->money($this->summaries->availableAdvance($partyId, 'supplier', $context->dateTo, $context->cutoff('supplier'))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reconciliation(Party $party, float $customerPosition, float $supplierPosition): array
    {
        $pendingSettlement = (float) PartySettlement::query()
            ->where('party_id', $party->id)
            ->where('status', PartySettlement::STATUS_PENDING)
            ->sum('amount');

        return [
            'customer_receivable' => $this->money(max($customerPosition, 0)),
            'supplier_payable' => $this->money(max($supplierPosition, 0)),
            'net' => $this->money($customerPosition - $supplierPosition),
            'nettable' => $this->money(max(min($customerPosition, $supplierPosition) - $pendingSettlement, 0)),
            'pending_settlement' => $this->money($pendingSettlement),
            'auto_netting' => false,
        ];
    }

    /**
     * @param  list<string>  $roles
     * @return array<string, mixed>
     */
    private function partyPayload(Party $party, array $roles): array
    {
        return [
            'id' => $party->id,
            'type' => $party->type instanceof \BackedEnum ? $party->type->value : (string) $party->type,
            'name' => $party->company_name ?: $party->name,
            'company_name' => $party->company_name,
            'contact_name' => $party->name,
            'email' => $party->email,
            'phone' => $party->phone,
            'tax_number' => $party->tax_number,
            'credit_limit' => $party->credit_limit,
            'address' => [
                'line_1' => $party->address_line_1,
                'line_2' => $party->address_line_2,
                'city' => $party->city,
                'state' => $party->state,
                'postal_code' => $party->postal_code,
                'country_code' => $party->country_code,
            ],
            'notes' => $party->notes,
            'roles' => $roles,
            'archived' => $party->trashed(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function permissions(User $viewer, Party $party, StatementContext $context): array
    {
        return [
            'sales_view' => $context->canSales,
            'sales_manage' => FinanceAuthorization::allows($viewer, 'finance.sales.manage'),
            'purchases_view' => $context->canPurchases,
            'purchases_manage' => FinanceAuthorization::allows($viewer, 'finance.purchases.manage'),
            'cash_view' => $context->canCash,
            'cash_receive' => FinanceAuthorization::allows($viewer, 'finance.cash.receive'),
            'cash_pay' => FinanceAuthorization::allows($viewer, 'finance.cash.pay'),
            'party_edit' => $viewer->can('update', $party),
        ];
    }

    private function money(float|int $value): string
    {
        return number_format((float) $value, 4, '.', '');
    }
}
