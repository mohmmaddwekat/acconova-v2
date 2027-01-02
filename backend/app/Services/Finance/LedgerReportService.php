<?php

namespace App\Services\Finance;

use App\Models\FinancialDocument;
use App\Models\Party;
use App\Services\Parties\PartyBalanceSummary;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads the general ledger: the trial balance, the lines behind any figure in it,
 * and the check that the ledger agrees with the customer and supplier balances.
 */
class LedgerReportService
{
    public function __construct(
        private readonly LedgerPostingService $posting,
        private readonly PartyBalanceSummary $balances,
    ) {}

    /**
     * Opening balance, movement and closing balance for every account that has activity.
     *
     * Balances are signed debit minus credit, so assets read positive and
     * liabilities, equity and income read negative.
     *
     * @return array{
     *     from: string, to: string, currencies: list<string>, balanced: bool,
     *     accounts: list<array{code: string, name: string, type: string, opening: float, debit: float, credit: float, closing: float}>,
     *     totals: array{opening: float, debit: float, credit: float, closing: float}
     * }
     */
    public function trialBalance(CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null): array
    {
        $currency = $currency ?: $this->baseCurrency();

        $rows = $this->lines($currency)
            ->where('e.entry_date', '<', $to->addDay()->toDateString())
            ->groupBy('l.account_code')
            ->selectRaw('l.account_code as code')
            ->selectRaw('SUM(CASE WHEN e.entry_date < ? THEN l.debit - l.credit ELSE 0 END) as opening', [$from->toDateString()])
            ->selectRaw('SUM(CASE WHEN e.entry_date >= ? THEN l.debit ELSE 0 END) as debit', [$from->toDateString()])
            ->selectRaw('SUM(CASE WHEN e.entry_date >= ? THEN l.credit ELSE 0 END) as credit', [$from->toDateString()])
            ->get()
            ->keyBy('code');

        $accounts = [];

        foreach ($rows as $code => $row) {
            $account = LedgerAccounts::ALL[$code] ?? ['name' => (string) $code, 'type' => 'other'];
            $opening = round((float) $row->opening, 4);
            $debit = round((float) $row->debit, 4);
            $credit = round((float) $row->credit, 4);

            $accounts[] = [
                'code' => (string) $code,
                'name' => $account['name'],
                'type' => $account['type'],
                'opening' => $opening,
                'debit' => $debit,
                'credit' => $credit,
                'closing' => round($opening + $debit - $credit, 4),
            ];
        }

        usort($accounts, fn (array $a, array $b): int => strcmp($a['code'], $b['code']));

        $totals = [
            'opening' => round(array_sum(array_column($accounts, 'opening')), 4),
            'debit' => round(array_sum(array_column($accounts, 'debit')), 4),
            'credit' => round(array_sum(array_column($accounts, 'credit')), 4),
            'closing' => round(array_sum(array_column($accounts, 'closing')), 4),
        ];

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'currencies' => $this->currencies(),
            'currency' => $currency,
            'base_currency' => $this->baseCurrency(),
            'balanced' => abs($totals['opening']) < 0.0001 && abs($totals['debit'] - $totals['credit']) < 0.0001 && abs($totals['closing']) < 0.0001,
            'accounts' => $accounts,
            'totals' => $totals,
        ];
    }

    /**
     * The journal lines that make up one account's movement in a period, with the document each came from.
     *
     * @return list<array{entry_id: int, date: string, reference: string, event: string, source_type: string, source_id: int, source_url: string|null, party_id: int|null, party_name: string|null, debit: float, credit: float}>
     */
    public function accountLines(string $account, CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null, int $limit = 500, ?string $category = null): array
    {
        $currency = $currency ?: $this->baseCurrency();

        $rows = $this->lines($currency)
            ->leftJoin('parties as p', function ($join): void {
                $join->on('p.id', '=', 'l.party_id')->on('p.organization_id', '=', 'e.organization_id');
            })
            ->where('l.account_code', $account)
            ->when($category !== null, fn ($query) => $category === 'other' ? $query->where(fn ($inner) => $inner->whereNull('l.category')->orWhere('l.category', 'other')) : $query->where('l.category', $category))
            ->where('e.entry_date', '>=', $from->toDateString())
            ->where('e.entry_date', '<', $to->addDay()->toDateString())
            ->orderBy('e.entry_date')
            ->orderBy('e.id')
            ->limit($limit)
            ->get(['e.id as entry_id', 'e.entry_date', 'e.reference', 'e.event', 'e.source_type', 'e.source_id', 'e.currency', 'l.party_id', 'p.name as party_name', 'l.debit', 'l.credit']);

        $documentKinds = FinancialDocument::query()
            ->whereIn('id', $rows->whereIn('source_type', [LedgerPostingService::TYPE_DOCUMENT, LedgerPostingService::TYPE_COGS])->pluck('source_id')->unique())
            ->pluck('kind', 'id');

        return $rows->map(fn ($row): array => [
            'entry_id' => (int) $row->entry_id,
            'date' => substr((string) $row->entry_date, 0, 10),
            'reference' => (string) $row->reference,
            'event' => (string) $row->event,
            'source_type' => (string) $row->source_type,
            'source_id' => (int) $row->source_id,
            'currency' => (string) $row->currency,
            'source_url' => $this->sourceUrl((string) $row->source_type, (int) $row->source_id, $row->party_id ? (int) $row->party_id : null, $documentKinds->get($row->source_id)),
            'party_id' => $row->party_id ? (int) $row->party_id : null,
            'party_name' => $row->party_name,
            'debit' => round((float) $row->debit, 4),
            'credit' => round((float) $row->credit, 4),
        ])->all();
    }

    /**
     * Sales, what the goods cost, and what running the business cost, straight from the ledger. Every line carries the
     * account (and the category for expenses) so the screen can open the entries behind it.
     *
     * @return array{
     *     from: string, to: string, currencies: list<string>,
     *     revenue: float, sales_discounts: float, cost_of_goods: float, gross_profit: float,
     *     other_income: list<array{category: string, amount: float}>, other_income_total: float,
     *     expenses: list<array{category: string, amount: float}>, expenses_total: float,
     *     net_profit: float
     * }
     */
    public function incomeStatement(CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null): array
    {
        $currency = $currency ?: $this->baseCurrency();

        $rows = $this->lines($currency)
            ->where('e.entry_date', '>=', $from->toDateString())
            ->where('e.entry_date', '<', $to->addDay()->toDateString())
            ->where(fn ($query) => $query->where('l.account_code', 'like', '4%')->orWhere('l.account_code', 'like', '5%'))
            ->groupBy('l.account_code', 'l.category')
            ->selectRaw('l.account_code as account, l.category as category, SUM(l.credit - l.debit) as net')
            ->get();

        $revenue = $discounts = $cogs = 0.0;
        $income = $expenses = [];

        foreach ($rows as $row) {
            $net = (float) $row->net;
            $category = $row->category ?: 'other';

            match ($row->account) {
                '4000' => $revenue += $net,
                '4200' => $discounts += -$net,
                '5000' => $cogs += -$net,
                '4100' => $income[$category] = ($income[$category] ?? 0.0) + $net,
                default => $expenses[$category] = ($expenses[$category] ?? 0.0) + -$net,
            };
        }

        $listed = function (array $amounts): array {
            arsort($amounts);

            return array_values(array_map(fn (string $category, float $amount): array => ['category' => $category, 'amount' => round($amount, 4)], array_keys($amounts), $amounts));
        };

        $gross = $revenue - $discounts - $cogs;
        $otherIncome = array_sum($income);
        $expenseTotal = array_sum($expenses);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'currencies' => $this->currencies(),
            'currency' => $currency,
            'base_currency' => $this->baseCurrency(),
            'revenue' => round($revenue, 4),
            'sales_discounts' => round($discounts, 4),
            'cost_of_goods' => round($cogs, 4),
            'gross_profit' => round($gross, 4),
            'other_income' => $listed($income),
            'other_income_total' => round($otherIncome, 4),
            'expenses' => $listed($expenses),
            'expenses_total' => round($expenseTotal, 4),
            'net_profit' => round($gross + $otherIncome - $expenseTotal, 4),
        ];
    }

    /**
     * What the business owns and owes on a date. Equity includes the profit earned so far, so it always balances.
     *
     * @return array{
     *     as_of: string, currencies: list<string>, balanced: bool,
     *     assets: list<array{code: string, name: string, amount: float}>, assets_total: float,
     *     liabilities: list<array{code: string, name: string, amount: float}>, liabilities_total: float,
     *     equity: list<array{code: string, name: string, amount: float}>, equity_total: float,
     *     stock_check: array{ledger: float, counted: float, difference: float}|null
     * }
     */
    public function balanceSheet(CarbonImmutable $asOf, ?string $currency = null): array
    {
        $currency = $currency ?: $this->baseCurrency();

        $balances = $this->lines($currency)
            ->where('e.entry_date', '<', $asOf->addDay()->toDateString())
            ->groupBy('l.account_code')
            ->selectRaw('l.account_code as code, SUM(l.debit - l.credit) as balance')
            ->pluck('balance', 'code');

        $group = function (string $type, int $sign) use ($balances): array {
            $rows = [];

            foreach (LedgerAccounts::ALL as $code => $account) {
                $amount = round((float) ($balances[$code] ?? 0) * $sign, 4);

                if ($account['type'] === $type && abs($amount) >= 0.0001) {
                    $rows[] = ['code' => (string) $code, 'name' => $account['name'], 'amount' => $amount];
                }
            }

            return $rows;
        };

        $earnings = 0.0;

        foreach ($balances as $code => $balance) {
            if (str_starts_with((string) $code, '4') || str_starts_with((string) $code, '5')) {
                $earnings -= (float) $balance;
            }
        }

        $assets = $group('asset', 1);
        $liabilities = $group('liability', -1);
        $equity = $group('equity', -1);

        if (abs($earnings) >= 0.0001) {
            $equity[] = ['code' => 'earnings', 'name' => 'أرباح الفترة حتى هذا التاريخ', 'amount' => round($earnings, 4)];
        }

        // Partner current accounts can be debit (advances) or credit (profits payable).
        // Do not offset different partners or currencies against each other.
        $partnerBalances = $this->lines($currency)
            ->where('e.entry_date', '<', $asOf->addDay()->toDateString())
            ->where('l.account_code', '2300')
            ->groupBy('l.category', 'e.currency')
            ->selectRaw('SUM(l.debit - l.credit) as balance')
            ->get();
        $partnerReceivables = round((float) $partnerBalances->sum(fn ($row): float => max(0, (float) $row->balance)), 4);
        $partnerPayables = round((float) $partnerBalances->sum(fn ($row): float => max(0, -(float) $row->balance)), 4);
        $liabilities = array_values(array_filter($liabilities, fn (array $row): bool => $row['code'] !== '2300'));
        if ($partnerReceivables > 0) {
            $assets[] = ['code' => '2300', 'name' => 'سلف ومسحوبات الشركاء الزائدة', 'amount' => $partnerReceivables];
        }
        if ($partnerPayables > 0) {
            $liabilities[] = ['code' => '2300', 'name' => 'أرباح وأرصدة مستحقة للشركاء', 'amount' => $partnerPayables];
        }

        // Savings groups are receivables before payout, obligations afterwards.
        // Separate each group's position rather than netting unrelated groups.
        $savingsBalances = $this->lines($currency)
            ->where('e.entry_date', '<', $asOf->addDay()->toDateString())
            ->where('l.account_code', '1250')
            ->groupBy('l.category', 'e.currency')
            ->selectRaw('SUM(l.debit - l.credit) as balance')
            ->get();
        $savingsAssets = round((float) $savingsBalances->sum(fn ($row): float => max(0, (float) $row->balance)), 4);
        $savingsLiabilities = round((float) $savingsBalances->sum(fn ($row): float => max(0, -(float) $row->balance)), 4);
        $assets = array_values(array_filter($assets, fn (array $row): bool => $row['code'] !== '1250'));
        if ($savingsAssets > 0) {
            $assets[] = ['code' => '1250', 'name' => 'أرصدة الجمعيات المالية المستحقة لنا', 'amount' => $savingsAssets];
        }
        if ($savingsLiabilities > 0) {
            $liabilities[] = ['code' => '1250', 'name' => 'التزامات الجمعيات المالية', 'amount' => $savingsLiabilities];
        }

        $assetsTotal = round(array_sum(array_column($assets, 'amount')), 4);
        $liabilitiesTotal = round(array_sum(array_column($liabilities, 'amount')), 4);
        $equityTotal = round(array_sum(array_column($equity, 'amount')), 4);

        $stockCheck = null;
        if ($currency === $this->baseCurrency() && $asOf->isSameDay(CarbonImmutable::today())) {
            $counted = round((float) DB::table('inventory_balances as b')
                ->join('products as p', function ($join): void {
                    $join->on('p.id', '=', 'b.product_id')->on('p.organization_id', '=', 'b.organization_id');
                })
                ->where('b.organization_id', app(TenantContext::class)->id())
                ->where('b.on_hand', '>', 0)
                ->whereNull('p.deleted_at')
                ->whereIn('p.type', ['product', 'raw_material'])
                ->where('p.track_inventory', true)
                ->selectRaw('coalesce(sum(b.on_hand * coalesce(p.cost_price, 0)), 0) as value')
                ->value('value'), 4);

            $ledgerStock = round((float) ($balances['1200'] ?? 0), 4);
            $stockCheck = ['ledger' => $ledgerStock, 'counted' => $counted, 'difference' => round($ledgerStock - $counted, 4)];
        }

        return [
            'as_of' => $asOf->toDateString(),
            'currencies' => $this->currencies(),
            'currency' => $currency,
            'base_currency' => $this->baseCurrency(),
            'balanced' => abs($assetsTotal - $liabilitiesTotal - $equityTotal) < 0.0001,
            'assets' => $assets,
            'assets_total' => $assetsTotal,
            'liabilities' => $liabilities,
            'liabilities_total' => $liabilitiesTotal,
            'equity' => $equity,
            'equity_total' => $equityTotal,
            'stock_check' => $stockCheck,
        ];
    }

    /**
     * Compare the ledger's receivables and payables accounts with the sum of the party balances on the same date.
     *
     * @return array{
     *     as_of: string, currencies: list<string>,
     *     receivables: array<string, mixed>|null, payables: array<string, mixed>|null
     * }
     */
    public function reconciliation(CarbonImmutable $asOf): array
    {
        $currency = $this->baseCurrency();
        // The legacy party balances have a single, currency-less opening cutoff.
        // Do not report a matching total for foreign transactions until that
        // subledger can be reconciled separately by currency.
        $organization = app(TenantContext::class)->id();
        $currencies = DB::table('ledger_entries')->where('organization_id', $organization)
            ->where('entry_date', '<', $asOf->addDay()->toDateString())->distinct()->pluck('currency')->push($currency);
        foreach ([
            'financial_documents' => 'issue_date',
            'cash_movements' => 'movement_date',
            'party_adjustments' => 'adjustment_date',
            'party_settlements' => 'settlement_date',
        ] as $table => $date) {
            $currencies = $currencies->merge(DB::table($table)->where('organization_id', $organization)
                ->where($date, '<', $asOf->addDay()->toDateString())
                ->whereNotIn('status', ['draft', 'pending', 'rejected'])
                ->distinct()->pluck('currency'));
        }
        $currencies = $currencies->filter()->unique()->sort()->values()->all();
        $futureOpening = DB::table('party_opening_balances')->where('organization_id', $organization)
            ->where('as_of_date', '>', $asOf->toDateString())->exists();
        $reason = count(array_diff($currencies, [$currency])) > 0 ? 'multiple_currencies' : ($futureOpening ? 'opening_after_date' : null);
        $metadata = [
            'as_of' => $asOf->toDateString(),
            'currencies' => $currencies,
            'currency' => $currency,
            'unavailable_reason' => $reason,
        ];
        if ($reason !== null) {
            return [...$metadata, 'receivables' => null, 'payables' => null];
        }

        $parties = Party::withTrashed()->get(['id', 'name']);
        $positions = $this->balances->forParties($parties, true, true, true, Carbon::instance($asOf)->endOfDay());

        return [
            ...$metadata,
            'receivables' => $this->reconcileAccount('1100', 'customer_position', 1, $parties, $positions, $asOf),
            'payables' => $this->reconcileAccount('2000', 'supplier_position', -1, $parties, $positions, $asOf),
        ];
    }

    /**
     * @param  Collection<int, Party>  $parties
     * @param  array<int, array<string, float>>  $positions
     * @return array{account: string, ledger: float, parties: float, difference: float, matches: bool, differences: list<array<string, mixed>>}
     */
    private function reconcileAccount(string $account, string $position, int $sign, Collection $parties, array $positions, CarbonImmutable $asOf): array
    {
        $ledger = $this->lines($this->baseCurrency())
            ->where('l.account_code', $account)
            ->where('e.entry_date', '<', $asOf->addDay()->toDateString())
            ->groupBy('l.party_id')
            ->selectRaw('l.party_id, SUM(l.debit - l.credit) as balance')
            ->pluck('balance', 'party_id')
            ->map(fn ($balance): float => round((float) $balance * $sign, 4));

        $names = $parties->pluck('name', 'id');
        $ids = $ledger->keys()->filter()->merge(array_keys($positions))->unique();
        $differences = [];

        foreach ($ids as $id) {
            $inLedger = (float) ($ledger[$id] ?? 0);
            $inParty = round((float) ($positions[$id][$position] ?? 0), 4);
            $difference = round($inLedger - $inParty, 4);

            if (abs($difference) < 0.005) {
                continue;
            }

            $differences[] = [
                'party_id' => (int) $id,
                'party_name' => $names[$id] ?? '#'.$id,
                'ledger' => $inLedger,
                'party_balance' => $inParty,
                'difference' => $difference,
                'causes' => $this->posting->pendingForAccount((int) $id, $account, $asOf->toDateString(), $this->baseCurrency(), $sign),
            ];
        }

        $unassigned = round((float) ($ledger[''] ?? $ledger[0] ?? 0), 4);

        if (abs($unassigned) >= 0.005) {
            $differences[] = [
                'party_id' => null,
                'party_name' => null,
                'ledger' => $unassigned,
                'party_balance' => 0.0,
                'difference' => $unassigned,
                'causes' => [],
            ];
        }

        usort($differences, fn (array $a, array $b): int => abs($b['difference']) <=> abs($a['difference']));

        $ledgerTotal = round((float) $ledger->sum(), 4);
        $partyTotal = round(array_sum(array_column($positions, $position)), 4);

        return [
            'account' => $account,
            'ledger' => $ledgerTotal,
            'parties' => $partyTotal,
            'difference' => round($ledgerTotal - $partyTotal, 4),
            'matches' => $differences === [],
            'differences' => $differences,
        ];
    }

    /**
     * Ledger lines joined to their entries, already limited to this workspace.
     */
    private function lines(?string $currency = null): Builder
    {
        return DB::table('ledger_lines as l')
            ->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('e.organization_id', app(TenantContext::class)->id())
            ->where('e.currency', $currency ?: $this->baseCurrency());
    }

    /**
     * @return list<string>
     */
    private function currencies(): array
    {
        return DB::table('ledger_entries')
            ->where('organization_id', app(TenantContext::class)->id())
            ->distinct()
            ->pluck('currency')
            ->push($this->baseCurrency())->unique()->sort()->values()->all();
    }

    private function baseCurrency(): string
    {
        return strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }

    private function sourceUrl(string $type, int $id, ?int $partyId, ?string $documentKind): ?string
    {
        if (in_array($type, [LedgerPostingService::TYPE_DOCUMENT, LedgerPostingService::TYPE_COGS], true) && $documentKind !== null) {
            return ($documentKind === 'sale_invoice' ? '/app/invoices/sales/' : '/app/invoices/purchases/').$id;
        }

        if ($type === LedgerPostingService::TYPE_PARTNER) {
            return '/app/finance/partners';
        }

        return $partyId ? '/app/parties/'.$partyId : null;
    }
}
