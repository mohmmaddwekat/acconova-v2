<?php

namespace App\Services\Marketplace;

use App\Models\FinancialDocument;
use App\Models\InventoryBalance;
use App\Models\MarketplaceInstallation;
use App\Models\MarketplaceRelease;
use App\Models\Organization;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Finance\CurrencyRateRefresher;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Validation\ValidationException;

/**
 * The only door between a tool and AccoNova data. A capability runs only when all three hold: the installed release
 * declared and had approved the tool permission, the workspace plan includes the feature, and the signed-in user could
 * open the same data in AccoNova themselves. Every capability is read-only and tenant-scoped.
 */
final class MarketplaceGatewayService
{
    private const MAX_ROWS = 100;

    /** capability => [tool permission or null, plan feature or null, workspace permission or null] */
    public const CAPABILITIES = [
        'workspace.context' => [null, null, null],
        'features.list' => [null, null, null],
        'invoices.list' => ['read_invoices', null, 'finance.sales.view'],
        'invoices.aging' => ['read_invoices', null, 'finance.sales.view'],
        'invoices.debtors' => ['read_invoices', null, 'finance.sales.view'],
        'invoices.export' => ['read_invoices', null, 'finance.sales.view'],
        'sales.summary' => ['read_sales', null, 'finance.sales.view'],
        'parties.list' => ['read_parties', null, 'parties.view'],
        'products.list' => ['read_inventory', null, 'products.view'],
        'products.margins' => ['read_costs', null, 'products.view'],
        'settings.bank_accounts' => ['read_settings', null, null],
        'currencies.rates' => ['read_currency_rates', null, null],
    ];

    public function __construct(private readonly MarketplaceFeatureGate $gate) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function call(Organization $organization, User $user, MarketplaceInstallation $installation, MarketplaceRelease $release, string $capability, array $params = []): array
    {
        if (! isset(self::CAPABILITIES[$capability])) {
            throw ValidationException::withMessages(['capability' => ['Unknown capability.']]);
        }

        [$permission, $feature, $workspacePermission] = self::CAPABILITIES[$capability];

        if ($permission !== null && ! in_array($permission, (array) ($release->manifest['permissions'] ?? []), true)) {
            abort(403, 'The tool did not declare the permission this needs.');
        }

        $features = $this->gate->featureKeys($organization->id, $installation->tool->slug);

        $gated = $feature ?? ($release->manifest['feature_gates'][$capability] ?? null);

        if ($gated !== null && ! in_array($gated, $features, true)) {
            abort(403, 'Your plan does not include this feature.');
        }

        if ($workspacePermission !== null && ! WorkspaceFeaturePermissions::allows($user, $workspacePermission)) {
            abort(403, 'You do not have access to this data.');
        }

        return match ($capability) {
            'workspace.context' => ['workspace' => ['id' => $organization->id, 'name' => $organization->name], 'locale' => app()->getLocale(), 'version' => $installation->version, 'features' => $features],
            'features.list' => ['features' => $features],
            'invoices.list' => $this->invoices($params),
            'invoices.aging' => $this->aging(),
            'invoices.debtors' => $this->debtors(),
            'invoices.export' => $this->export(),
            'sales.summary' => $this->salesSummary($params),
            'parties.list' => $this->parties($params),
            'products.list' => $this->products($params),
            'products.margins' => $this->productMargins($params),
            'settings.bank_accounts' => $this->bankAccounts($organization),
            'currencies.rates' => $this->currencyRates($organization),
        };
    }

    private function limit(array $params): int
    {
        return max(1, min(self::MAX_ROWS, (int) ($params['limit'] ?? 50)));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function invoices(array $params): array
    {
        $query = FinancialDocument::query()->where('kind', 'sale_invoice')->with('party:id,name');

        if (! empty($params['overdue'])) {
            $query->where('balance_due', '>', 0)->whereDate('due_date', '<', now()->toDateString());
        }

        if (! empty($params['open'])) {
            $query->where('balance_due', '>', 0);
        }

        $rows = $query->latest('issue_date')->latest('id')->limit($this->limit($params))->get();

        return ['invoices' => $rows->map(fn (FinancialDocument $d): array => [
            'id' => $d->id,
            'number' => $d->number,
            'party' => $d->party?->name,
            'status' => $d->status,
            'issue_date' => $d->issue_date?->toDateString(),
            'due_date' => $d->due_date?->toDateString(),
            'currency' => $d->currency,
            'total' => (string) $d->total,
            'balance_due' => (string) $d->balance_due,
        ])->all()];
    }

    /**
     * Open balances per currency, split into "not due" and 1-30, 31-60, 61-90, 90+ days late. The database does the
     * adding, so every open invoice counts however many there are.
     *
     * @return array<string, mixed>
     */
    private function aging(): array
    {
        $today = now()->startOfDay();
        $due = 'COALESCE(due_date, issue_date)';
        $bucket = "CASE WHEN {$due} >= ? THEN 0 WHEN {$due} >= ? THEN 1 WHEN {$due} >= ? THEN 2 WHEN {$due} >= ? THEN 3 ELSE 4 END";
        $edges = [$today->toDateString(), $today->subDays(30)->toDateString(), $today->subDays(60)->toDateString(), $today->subDays(90)->toDateString()];

        $rows = FinancialDocument::query()->where('kind', 'sale_invoice')->where('balance_due', '>', 0)
            ->selectRaw("currency, {$bucket} as bucket, SUM(balance_due) as outstanding", $edges)
            ->groupBy('currency', 'bucket')->get();

        $out = [];

        foreach ($rows as $row) {
            $out[$row->currency] ??= ['buckets' => [0.0, 0.0, 0.0, 0.0, 0.0], 'total' => 0.0];
            $out[$row->currency]['buckets'][(int) $row->bucket] = (float) $row->outstanding;
            $out[$row->currency]['total'] = round($out[$row->currency]['total'] + (float) $row->outstanding, 4);
        }

        return ['currencies' => $out];
    }

    /** @return array<string, array<string, float>> outstanding per customer, grouped by currency */
    private function debtorTotals(): array
    {
        $rows = FinancialDocument::query()->where('kind', 'sale_invoice')->where('balance_due', '>', 0)
            ->selectRaw('currency, party_id, SUM(balance_due) as outstanding')->groupBy('currency', 'party_id')->get();
        $names = Party::query()->whereIn('id', $rows->pluck('party_id')->filter()->unique()->all())->pluck('name', 'id');
        $totals = [];

        foreach ($rows as $row) {
            $name = (string) ($names[$row->party_id] ?? '-');
            $totals[$row->currency][$name] = ($totals[$row->currency][$name] ?? 0) + (float) $row->outstanding;
        }

        return $totals;
    }

    /** @return array<string, mixed> */
    private function debtors(): array
    {
        return ['currencies' => collect($this->debtorTotals())->map(function (array $byName): array {
            arsort($byName);

            return collect($byName)->take(10)->map(fn (float $sum, string $name): array => ['name' => $name, 'outstanding' => $sum])->values()->all();
        })->all()];
    }

    /** @return array<string, mixed> */
    private function export(): array
    {
        $lines = ['currency,customer,outstanding'];

        foreach ($this->debtorTotals() as $currency => $byName) {
            foreach ($byName as $name => $sum) {
                $name = (string) $name;
                $safe = preg_match('/^[=+\\-@]/', $name) === 1 ? "'".$name : $name;
                $lines[] = $currency.',"'.str_replace('"', '""', $safe).'",'.number_format($sum, 2, '.', '');
            }
        }

        return ['csv' => implode("\n", $lines)];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function salesSummary(array $params): array
    {
        $days = max(1, min(365, (int) ($params['days'] ?? 30)));

        $rows = FinancialDocument::query()
            ->where('kind', 'sale_invoice')
            ->where('issue_date', '>=', now()->subDays($days)->toDateString())
            ->selectRaw('currency, COUNT(*) as invoices, SUM(total) as total, SUM(paid_total) as paid, SUM(balance_due) as outstanding')
            ->groupBy('currency')->get();

        return ['days' => $days, 'count' => (int) $rows->sum('invoices'), 'by_currency' => $rows->mapWithKeys(fn ($row): array => [$row->currency => [
            'total' => number_format((float) $row->total, 4, '.', ''),
            'paid' => number_format((float) $row->paid, 4, '.', ''),
            'outstanding' => number_format((float) $row->outstanding, 4, '.', ''),
        ]])->all()];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function parties(array $params): array
    {
        $query = Party::query()->orderBy('name');
        $search = trim((string) ($params['search'] ?? ''));

        if ($search !== '') {
            $query->where('name', 'like', '%'.addcslashes(mb_substr($search, 0, 80), '%_\\').'%');
        }

        return ['parties' => $query->limit($this->limit($params))->get()->map(fn (Party $p): array => [
            'id' => $p->id,
            'name' => $p->name,
            'type' => $p->type?->value,
            'email' => $p->email,
            'phone' => $p->phone,
        ])->all()];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    /**
     * The workspace currency (rate 1) and the rates its owner keeps in Settings, each as how much of the base currency one unit is worth.
     *
     * @return array<string, mixed>
     */
    private function currencyRates(Organization $organization): array
    {
        app(CurrencyRateRefresher::class)->refreshIfDue($organization);
        $organization->refresh();
        $preferences = $organization->preferences ?? [];
        $base = strtoupper((string) ($preferences['currency'] ?? 'ILS'));

        return ['base' => $base, 'rates' => collect([['code' => $base, 'rate' => '1', 'updated_at' => null]])->merge(collect((array) ($preferences['currency_rates'] ?? []))->filter(fn (array $row): bool => (float) ($row['rate'] ?? 0) > 0)->map(fn (array $row): array => [
            'code' => (string) ($row['code'] ?? ''),
            'rate' => (string) ($row['rate'] ?? '0'),
            'updated_at' => $row['updated_at'] ?? null,
        ]))->values()->all()];
    }

    /**
     * The bank accounts the workspace prints on its documents.
     *
     * @return array<string, mixed>
     */
    private function bankAccounts(Organization $organization): array
    {
        return ['bank_accounts' => collect((array) (($organization->preferences ?? [])['bank_accounts'] ?? []))->map(fn (array $account): array => [
            'id' => (string) ($account['id'] ?? ''),
            'bank_name' => (string) ($account['bank_name'] ?? ''),
            'account_name' => (string) ($account['account_name'] ?? ''),
            'iban' => (string) ($account['iban'] ?? ''),
            'account_number' => (string) ($account['account_number'] ?? ''),
            'is_primary' => (bool) ($account['is_primary'] ?? false),
        ])->values()->all()];
    }

    /**
     * Selling price against cost for products that have a cost, so a tool can work out margins.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function productMargins(array $params): array
    {
        $products = Product::query()->whereNotNull('cost_price')->where('unit_price', '>', 0)->orderBy('name')->limit($this->limit($params))->get();

        return ['products' => $products->map(fn (Product $p): array => [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'unit' => $p->unit,
            'unit_price' => (string) $p->unit_price,
            'cost_price' => (string) $p->cost_price,
            'margin_percent' => number_format(((float) $p->unit_price - (float) $p->cost_price) / (float) $p->unit_price * 100, 2, '.', ''),
        ])->all()];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function products(array $params): array
    {
        $products = Product::query()->orderBy('name')->limit($this->limit($params))->get();
        $stock = InventoryBalance::query()->whereIn('product_id', $products->pluck('id'))->selectRaw('product_id, SUM(on_hand) as on_hand')->groupBy('product_id')->pluck('on_hand', 'product_id');

        return ['products' => $products->map(fn (Product $p): array => [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'unit' => $p->unit,
            'unit_price' => (string) $p->unit_price,
            'on_hand' => $p->track_inventory ? (string) ($stock[$p->id] ?? '0') : null,
        ])->all()];
    }
}
