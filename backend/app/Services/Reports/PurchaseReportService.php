<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Purchase invoice values in one recorded currency; price comparisons use
 * matching recorded units, after line discounts and before tax.
 */
class PurchaseReportService
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function priceChanges(CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null): array
    {
        $currency = $this->currency($currency);
        [$previousFrom, $previousTo] = $this->previousRange($from, $to);
        $current = $this->productPrices($from, $to, $currency);
        $previous = $this->productPrices($previousFrom, $previousTo, $currency);

        $names = DB::table('products')->where('organization_id', $this->tenant->id())
            ->whereIn('id', array_keys($current))->pluck('name', 'id');
        $rows = [];
        $rise = 0.0;
        $drop = 0.0;
        $compared = 0;

        foreach ($current as $productId => $now) {
            $before = $previous[$productId] ?? null;
            $comparable = $now['price'] !== null && $before !== null && $before['price'] !== null && $now['unit'] === $before['unit'];
            $impact = $comparable ? ($now['price'] - $before['price']) * $now['quantity'] : null;

            if ($impact !== null) {
                $compared++;
                $impact > 0 ? $rise += $impact : $drop += $impact;
            }

            $rows[] = [
                'id' => $productId,
                'name' => (string) ($names[$productId] ?? $now['description']),
                'unit' => $now['unit'],
                'quantity' => $now['quantity'] === null ? null : round($now['quantity'], 4),
                'price' => $now['price'] === null ? null : round($now['price'], 4),
                'previous_price' => $comparable ? round($before['price'], 4) : null,
                'last_price' => $now['last_price'] === null ? null : round($now['last_price'], 4),
                'change_percent' => $comparable && $before['price'] > 0 ? round(($now['price'] - $before['price']) / $before['price'] * 100, 1) : null,
                'impact' => $impact === null ? null : round($impact, 2),
            ];
        }

        usort($rows, fn (array $a, array $b): int => abs($b['impact'] ?? 0) <=> abs($a['impact'] ?? 0));

        return [
            'currency' => $currency,
            'available_currencies' => $this->availableCurrencies(),
            'rows' => $rows,
            'totals' => [
                'rise' => $compared > 0 ? round($rise, 2) : null,
                'drop' => $compared > 0 ? round($drop, 2) : null,
                'compared_products' => $compared,
                'linked_products' => count($rows),
            ],
            'previous_from' => $previousFrom->toDateString(),
            'previous_to' => $previousTo->toDateString(),
        ];
    }

    public function suppliers(CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null): array
    {
        $currency = $this->currency($currency);
        [$previousFrom, $previousTo] = $this->previousRange($from, $to);

        $documents = $this->documents($currency)
            ->leftJoin('parties as p', function ($join): void {
                $join->on('p.id', '=', 'd.party_id')->on('p.organization_id', '=', 'd.organization_id');
            })
            ->where('d.issue_date', '>=', $from->toDateString())
            ->where('d.issue_date', '<', $to->addDay()->toDateString())
            ->selectRaw("coalesce(d.party_id, 0) as entity_id, max(coalesce(nullif(p.company_name, ''), p.name)) as name, sum(d.total) as purchases, count(*) as invoices, max(d.issue_date) as last_date")
            ->groupBy('entity_id')
            ->orderByDesc('purchases')
            ->get();

        $current = $this->prices($from, $to, $currency, bySupplier: true);
        $previous = $this->prices($previousFrom, $previousTo, $currency, bySupplier: true);

        // Only the remaining positive balance on live purchase invoices.
        // No sales, payment movements, advances, opening balances or party adjustments.
        $owed = $this->documents($currency)
            ->whereIn('d.party_id', $documents->pluck('entity_id')->filter()->all())
            ->where('d.balance_due', '>', 0)
            ->selectRaw('d.party_id, sum(d.balance_due) as outstanding')
            ->groupBy('d.party_id')->pluck('outstanding', 'party_id');

        $total = (float) $documents->sum('purchases');
        $rows = [];

        foreach ($documents as $document) {
            $supplierId = (int) $document->entity_id;
            $now = 0.0;
            $then = 0.0;
            $compared = 0;

            foreach ($current[$supplierId] ?? [] as $productId => $row) {
                $before = $previous[$supplierId][$productId] ?? null;
                if ($row['price'] !== null && $before !== null && $before['price'] !== null && $row['unit'] === $before['unit']) {
                    $now += $row['price'] * $row['quantity'];
                    $then += $before['price'] * $row['quantity'];
                    $compared++;
                }
            }

            $rows[] = [
                'id' => $supplierId,
                'name' => (string) ($document->name ?? ''),
                'purchases' => round((float) $document->purchases, 2),
                'share' => $total > 0 ? round((float) $document->purchases / $total * 100, 1) : null,
                'invoices' => (int) $document->invoices,
                'last_date' => substr((string) $document->last_date, 0, 10),
                'price_change_percent' => $then > 0 ? round(($now - $then) / $then * 100, 1) : null,
                'compared_products' => $compared,
                'linked_products' => count($current[$supplierId] ?? []),
                'we_owe' => $supplierId > 0 ? round((float) ($owed[$supplierId] ?? 0), 2) : null,
            ];
        }

        return [
            'currency' => $currency,
            'available_currencies' => $this->availableCurrencies(),
            'rows' => $rows,
            'totals' => [
                'purchases' => round($total, 2),
                'suppliers' => count(array_filter($rows, fn (array $row): bool => $row['id'] > 0)),
                'we_owe' => round(array_sum(array_column($rows, 'we_owe')), 2),
            ],
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function previousRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = $from->diffInDays($to) + 1;
        $previousTo = $from->subDay();

        return [$previousTo->subDays($days - 1), $previousTo];
    }

    public function productPrices(CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null): array
    {
        return $this->prices($from, $to, $this->currency($currency), bySupplier: false)[0] ?? [];
    }

    /**
     * Aggregate only within a product and an exact unit. If any line in a group
     * has unknown/mixed units, estimated price or invalid quantity, do not
     * present a partly calculated price as complete.
     */
    private function prices(CarbonImmutable $from, CarbonImmutable $to, string $currency, bool $bySupplier): array
    {
        $groups = [];
        $lines = $this->documents($currency)
            ->join('financial_document_lines as l', function ($join): void {
                $join->on('l.financial_document_id', '=', 'd.id')->on('l.organization_id', '=', 'd.organization_id');
            })
            ->whereNotNull('l.product_id')
            ->where('d.issue_date', '>=', $from->toDateString())
            ->where('d.issue_date', '<', $to->addDay()->toDateString())
            ->orderBy('d.issue_date')->orderBy('l.id')
            ->select(['d.party_id', 'l.product_id', 'l.description', 'l.unit_snapshot', 'l.quantity', 'l.line_subtotal', 'l.line_discount', 'l.price_status'])
            ->cursor();

        foreach ($lines as $line) {
            $supplier = $bySupplier ? (int) $line->party_id : 0;
            $product = (int) $line->product_id;
            $unit = trim((string) $line->unit_snapshot);
            $quantity = (float) $line->quantity;
            $amount = (float) $line->line_subtotal - (float) $line->line_discount;
            $group = $groups[$supplier][$product] ?? [
                'description' => (string) $line->description, 'unit' => $unit,
                'quantity' => 0.0, 'amount' => 0.0, 'last_price' => null, 'valid' => true,
            ];
            if ($unit === '' || $group['unit'] !== $unit || $quantity <= 0 || $amount < 0 || $line->price_status === 'estimated') {
                $group['valid'] = false;
            }
            if ($group['valid']) {
                $group['quantity'] += $quantity;
                $group['amount'] += $amount;
                $group['last_price'] = $amount / $quantity;
            }
            $groups[$supplier][$product] = $group;
        }

        foreach ($groups as $supplier => $products) {
            foreach ($products as $product => $group) {
                $valid = $group['valid'] && $group['quantity'] > 0;
                $groups[$supplier][$product] = [
                    'description' => $group['description'],
                    'unit' => $valid ? $group['unit'] : null,
                    'quantity' => $valid ? $group['quantity'] : null,
                    'last_price' => $valid ? $group['last_price'] : null,
                    'price' => $valid ? $group['amount'] / $group['quantity'] : null,
                ];
            }
        }

        return $groups;
    }

    private function documents(string $currency): Builder
    {
        return DB::table('financial_documents as d')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'purchase_invoice')
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->where('d.currency', $currency);
    }

    private function currency(?string $currency): string
    {
        return $currency ?? strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
    }

    private function availableCurrencies(): array
    {
        return DB::table('financial_documents')->where('organization_id', $this->tenant->id())
            ->where('kind', 'purchase_invoice')->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->distinct()->pluck('currency')->push($this->currency(null))
            ->filter(fn ($code): bool => is_string($code) && preg_match('/^[A-Z]{3}$/', $code) === 1)
            ->unique()->sort()->values()->all();
    }
}
