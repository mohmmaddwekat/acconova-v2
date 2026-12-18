<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Is this period better than the one before it? The main figures side by side, and what moved the most.
 */
class PeriodComparisonService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly IncomeStatementService $statements,
        private readonly SalesReportService $sales,
    ) {}

    /**
     * @param  string  $against  'previous' (the period of the same length just before) or 'last_year' (the same dates a year ago)
     * @return array<string, mixed>
     */
    public function compare(CarbonImmutable $from, CarbonImmutable $to, string $against): array
    {
        if ($against === 'last_year') {
            $previousFrom = $from->subYear();
            $previousTo = $to->subYear();
        } else {
            $days = $from->diffInDays($to) + 1;
            $previousTo = $from->subDay();
            $previousFrom = $previousTo->subDays($days - 1);
        }

        return DB::transaction(fn () => $this->compareConsistently($from, $to, $against, $previousFrom, $previousTo));
    }

    private function compareConsistently(CarbonImmutable $from, CarbonImmutable $to, string $against, CarbonImmutable $previousFrom, CarbonImmutable $previousTo): array
    {
        $current = $this->figures($from, $to);
        $previous = $this->figures($previousFrom, $previousTo);

        $metrics = [];

        foreach ($current as $key => $value) {
            $metrics[] = ['key' => $key, 'value' => $value === null ? null : round($value, 2), 'previous' => $previous[$key] === null ? null : round($previous[$key], 2)];
        }

        return [
            'currency' => strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS')),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'previous_from' => $previousFrom->toDateString(),
            'previous_to' => $previousTo->toDateString(),
            'against' => $against,
            'metrics' => $metrics,
            'products' => $this->movers('product', $from, $to, $previousFrom, $previousTo),
            'customers' => $this->movers('customer', $from, $to, $previousFrom, $previousTo),
        ];
    }

    /** @return array<string, float|null> */
    private function figures(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $statement = $this->statements->forRange($from, $to)['totals'];
        $sales = $this->sales->forRange($from, $to)['totals'];

        $purchases = (float) DB::table('financial_documents')
            ->where('organization_id', $this->tenant->id())
            ->where('kind', 'purchase_invoice')
            ->whereIn('status', IncomeStatementService::LIVE_STATUSES)
            ->where('issue_date', '>=', $from->toDateString())
            ->where('issue_date', '<', $to->addDay()->toDateString())
            ->sum('total');

        $cash = DB::table('cash_movements')
            ->where('organization_id', $this->tenant->id())
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where(fn ($q) => $q->where('method', '!=', 'check')->orWhereIn('check_status', ['pending', 'cleared']))
            ->where('movement_date', '>=', $from->toDateString())
            ->where('movement_date', '<', $to->addDay()->toDateString())
            ->selectRaw("coalesce(sum(case when direction = 'incoming' then amount else 0 end), 0) as money_in, coalesce(sum(case when direction = 'outgoing' then amount else 0 end), 0) as money_out")
            ->first();

        return [
            'revenue' => (float) $statement['revenue'],
            'invoices' => (float) $sales['invoices'],
            'average_invoice' => (float) $sales['average_invoice'],
            'gross_profit' => $statement['gross_profit'],
            'expenses' => (float) $statement['expenses_total'] + (float) $statement['wages'],
            'net_profit' => $statement['net_profit'],
            'purchases' => $purchases,
            'money_in' => (float) ($cash->money_in ?? 0),
            'money_out' => (float) ($cash->money_out ?? 0),
        ];
    }

    /**
     * Products or customers whose sales changed the most, up and down.
     *
     * @return array{up: list<array<string, mixed>>, down: list<array<string, mixed>>}
     */
    private function movers(string $dimension, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $previousFrom, CarbonImmutable $previousTo): array
    {
        $current = $this->revenueBy($dimension, $from, $to);
        $previous = $this->revenueBy($dimension, $previousFrom, $previousTo);

        $names = $dimension === 'customer'
            ? DB::table('parties')->whereIn('id', array_unique([...array_keys($current), ...array_keys($previous)]))->get(['id', 'name', 'company_name'])
                ->mapWithKeys(fn ($party): array => [(int) $party->id => $party->company_name ?: $party->name])
            : DB::table('products')->whereIn('id', array_unique([...array_keys($current), ...array_keys($previous)]))->pluck('name', 'id');

        $rows = [];

        foreach (array_unique([...array_keys($current), ...array_keys($previous)]) as $id) {
            $now = $current[$id] ?? 0.0;
            $before = $previous[$id] ?? 0.0;

            if ($id === 0 || abs($now - $before) < 0.005) {
                continue;
            }

            $rows[] = [
                'id' => (int) $id,
                'name' => (string) ($names[$id] ?? ''),
                'value' => round($now, 2),
                'previous' => round($before, 2),
                'change' => round($now - $before, 2),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['change'] <=> $a['change']);

        return [
            'up' => array_values(array_filter(array_slice($rows, 0, 5), fn (array $row): bool => $row['change'] > 0)),
            'down' => array_values(array_filter(array_slice(array_reverse($rows), 0, 5), fn (array $row): bool => $row['change'] < 0)),
        ];
    }

    /** @return array<int, float> */
    private function revenueBy(string $dimension, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $column = $dimension === 'customer' ? 'd.party_id' : 'l.product_id';

        return DB::table('financial_document_lines as l')
            ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'sale_invoice')
            ->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->where('d.issue_date', '>=', $from->toDateString())
            ->where('d.issue_date', '<', $to->addDay()->toDateString())
            ->selectRaw("coalesce($column, 0) as entity_id, sum(l.line_subtotal - l.line_discount) as revenue")
            ->groupBy('entity_id')
            ->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->entity_id => (float) $row->revenue])
            ->all();
    }
}
