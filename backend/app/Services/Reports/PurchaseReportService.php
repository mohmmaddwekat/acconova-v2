<?php

namespace App\Services\Reports;

use App\Models\Party;
use App\Services\Parties\PartyBalanceSummary;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Buying: did the price of what I buy go up, and from whom do I buy most?
 */
class PurchaseReportService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PartyBalanceSummary $balances,
    ) {}

    /**
     * Price of each product bought in the range against the previous range of the same length. The price is what was
     * paid on average (before tax, after discount); the impact is the extra cost of the quantity bought now.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, float>, previous_from: string, previous_to: string}
     */
    public function priceChanges(CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$previousFrom, $previousTo] = $this->previousRange($from, $to);

        $current = $this->productPrices($from, $to);
        $previous = $this->productPrices($previousFrom, $previousTo);

        $names = DB::table('products')->whereIn('id', array_keys($current))->pluck('name', 'id');
        $rows = [];
        $rise = 0.0;
        $drop = 0.0;

        foreach ($current as $productId => $now) {
            $before = $previous[$productId] ?? null;
            $impact = $before === null ? null : ($now['price'] - $before['price']) * $now['quantity'];

            if ($impact !== null) {
                $impact > 0 ? $rise += $impact : $drop += $impact;
            }

            $rows[] = [
                'id' => $productId,
                'name' => (string) ($names[$productId] ?? $now['description']),
                'quantity' => round($now['quantity'], 2),
                'price' => round($now['price'], 4),
                'previous_price' => $before === null ? null : round($before['price'], 4),
                'last_price' => round($now['last_price'], 4),
                'change_percent' => $before === null || $before['price'] <= 0 ? null : round(($now['price'] - $before['price']) / $before['price'] * 100, 1),
                'impact' => $impact === null ? null : round($impact, 2),
            ];
        }

        usort($rows, fn (array $a, array $b): int => abs($b['impact'] ?? 0) <=> abs($a['impact'] ?? 0));

        return [
            'rows' => $rows,
            'totals' => ['rise' => round($rise, 2), 'drop' => round($drop, 2)],
            'previous_from' => $previousFrom->toDateString(),
            'previous_to' => $previousTo->toDateString(),
        ];
    }

    /**
     * Each supplier bought from in the range: how much, how much of all purchases, whether their prices moved against
     * the previous range, and what is still owed to them.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, float|int>}
     */
    public function suppliers(CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$previousFrom, $previousTo] = $this->previousRange($from, $to);

        $documents = DB::table('financial_documents as d')
            ->leftJoin('parties as p', 'p.id', '=', 'd.party_id')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'purchase_invoice')
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->whereBetween('d.issue_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("coalesce(d.party_id, 0) as entity_id, max(coalesce(nullif(p.company_name, ''), p.name)) as name, sum(d.total) as purchases, count(*) as invoices, max(d.issue_date) as last_date")
            ->groupBy('entity_id')
            ->orderByDesc('purchases')
            ->get();

        $current = $this->supplierProductPrices($from, $to);
        $previous = $this->supplierProductPrices($previousFrom, $previousTo);

        $owed = collect($this->balances->forParties(Party::query()->whereIn('id', $documents->pluck('entity_id')->filter()->all())->get(['id']), true, true, true))
            ->map(fn (array $position): float => (float) $position['we_owe']);

        $total = (float) $documents->sum('purchases');
        $rows = [];

        foreach ($documents as $document) {
            $supplierId = (int) $document->entity_id;
            $now = 0.0;
            $then = 0.0;

            foreach ($current[$supplierId] ?? [] as $productId => $row) {
                if (isset($previous[$supplierId][$productId])) {
                    $now += $row['price'] * $row['quantity'];
                    $then += $previous[$supplierId][$productId]['price'] * $row['quantity'];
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
                'we_owe' => round((float) ($owed[$supplierId] ?? 0), 2),
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [
                'purchases' => round($total, 2),
                'suppliers' => count($rows),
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

    /** @return array<int, array{price: float, quantity: float, last_price: float, description: string}> */
    public function productPrices(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->purchaseLines($from, $to)
            ->selectRaw('l.product_id as entity_id, max(l.description) as description, sum(l.line_subtotal - l.line_discount) as amount, sum(l.quantity) as quantity')
            ->groupBy('entity_id')
            ->get();

        $last = $this->purchaseLines($from, $to)
            ->orderBy('d.issue_date')
            ->orderBy('l.id')
            ->get(['l.product_id', 'l.unit_price'])
            ->mapWithKeys(fn ($row): array => [(int) $row->product_id => (float) $row->unit_price]);

        $result = [];

        foreach ($rows as $row) {
            $quantity = (float) $row->quantity;

            if ($quantity <= 0) {
                continue;
            }

            $result[(int) $row->entity_id] = [
                'price' => (float) $row->amount / $quantity,
                'quantity' => $quantity,
                'last_price' => (float) ($last[(int) $row->entity_id] ?? 0),
                'description' => (string) $row->description,
            ];
        }

        return $result;
    }

    /** @return array<int, array<int, array{price: float, quantity: float}>> supplier => product => */
    private function supplierProductPrices(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $result = [];

        $rows = $this->purchaseLines($from, $to)
            ->selectRaw('coalesce(d.party_id, 0) as supplier_id, l.product_id as entity_id, sum(l.line_subtotal - l.line_discount) as amount, sum(l.quantity) as quantity')
            ->groupBy('supplier_id', 'entity_id')
            ->get();

        foreach ($rows as $row) {
            if ((float) $row->quantity > 0) {
                $result[(int) $row->supplier_id][(int) $row->entity_id] = [
                    'price' => (float) $row->amount / (float) $row->quantity,
                    'quantity' => (float) $row->quantity,
                ];
            }
        }

        return $result;
    }

    private function purchaseLines(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('financial_document_lines as l')
            ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'purchase_invoice')
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->whereNotNull('l.product_id')
            ->whereDate('d.issue_date', '>=', $from->toDateString())
            ->whereDate('d.issue_date', '<=', $to->toDateString());
    }
}
