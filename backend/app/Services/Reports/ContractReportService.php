<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ContractReportService
{
    /** Current state of the contract cohort, not historical state or a payment obligation balance. */
    public function query(int $organization, array $filters): Builder
    {
        $from = $filters['from'];
        $to = $filters['to'];
        $today = today()->toDateString();
        $obligations = DB::table('procurement_contract_obligations')
            ->where('organization_id', $organization)
            ->selectRaw('contract_id, COUNT(*) as obligation_count')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count")
            ->selectRaw("SUM(CASE WHEN status = 'pending' AND due_on < ? THEN 1 ELSE 0 END) as overdue_count", [$today])
            ->selectRaw('SUM(CASE WHEN due_on >= ? AND due_on <= ? THEN 1 ELSE 0 END) as due_count', [$from, $to])
            ->selectRaw("SUM(CASE WHEN due_on >= ? AND due_on <= ? AND status = 'completed' THEN 1 ELSE 0 END) as completed_due", [$from, $to])
            ->selectRaw("SUM(CASE WHEN due_on >= ? AND due_on <= ? AND status = 'waived' THEN 1 ELSE 0 END) as waived_due", [$from, $to])
            ->groupBy('contract_id');
        $query = DB::table('procurement_contracts as c')->where('c.organization_id', $organization)
            ->leftJoin('parties as p', function ($join): void {
                $join->on('p.id', '=', 'c.supplier_id')->on('p.organization_id', '=', 'c.organization_id');
            })
            ->leftJoinSub($obligations, 'o', 'o.contract_id', '=', 'c.id')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('c.status', $status))
            ->when($filters['currency'] ?? null, fn ($q, $currency) => $q->where('c.currency', $currency))
            ->when($filters['supplier_id'] ?? null, fn ($q, $supplier) => $q->where('c.supplier_id', $supplier));
        if ($filters['basis'] === 'obligation_due') {
            $query->where('o.due_count', '>', 0);
        } elseif ($filters['basis'] !== 'portfolio') {
            $date = match ($filters['basis']) {
                'start' => 'c.starts_on',
                'created' => 'c.created_at',
                default => 'c.ends_on',
            };
            $query->where($date, '>=', $from)->where($date, '<', CarbonImmutable::parse($to)->addDay()->toDateString());
        }

        return $query->select([
            'c.id', 'c.number', 'c.title', 'c.supplier_id', 'p.name', 'p.company_name', 'c.tender_id',
            'c.status', 'c.currency', 'c.value', 'c.starts_on', 'c.ends_on', 'c.notice_days',
            'o.obligation_count', 'o.pending_count', 'o.overdue_count', 'o.due_count', 'o.completed_due', 'o.waived_due',
        ])->orderBy('c.ends_on')->orderBy('c.id');
    }

    public function row(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'number' => $row->number,
            'title' => $row->title,
            'supplier_id' => (int) $row->supplier_id,
            'supplier' => $row->company_name ?: $row->name,
            'tender_linked' => $row->tender_id !== null,
            'status' => $row->status,
            'currency' => $row->currency,
            'value' => (float) $row->value,
            'starts_on' => $row->starts_on,
            'ends_on' => $row->ends_on,
            'obligations' => (int) $row->obligation_count,
            'pending' => (int) $row->pending_count,
            ...$this->indicators($row),
        ];
    }

    private function indicators(object $row): array
    {
        $active = $row->status === 'active';

        return [
            'renewal_due' => $active && $row->ends_on <= CarbonImmutable::today()->addDays((int) $row->notice_days)->toDateString(),
            'expired_active' => $active && $row->ends_on < today()->toDateString(),
            'overdue_active' => $active ? (int) $row->overdue_count : 0,
            'due_in_period' => (int) $row->due_count,
            'completed_due' => (int) $row->completed_due,
            'waived_due' => (int) $row->waived_due,
        ];
    }

    /** Aggregate all matching contracts once; never multiply values by obligation count. */
    public function summarize(int $organization, array $filters, bool $includeRows = true): array
    {
        $totals = ['contracts' => 0, 'by_status' => [], 'renewal_due' => 0, 'expired_active' => 0, 'overdue_active' => 0,
            'due_in_period' => 0, 'completed_due' => 0, 'waived_due' => 0];
        $rows = $currencies = [];
        $query = $this->query($organization, $filters);
        if (! $includeRows) {
            // The advisor does not need titles, supplier names, document IDs or any other row details.
            $query->select([
                'c.status', 'c.currency', 'c.value', 'c.ends_on', 'c.notice_days',
                'o.overdue_count', 'o.due_count', 'o.completed_due', 'o.waived_due',
            ]);
        }

        foreach ($query->cursor() as $record) {
            $row = $includeRows ? $this->row($record) : [
                'status' => $record->status,
                'currency' => $record->currency,
                'value' => (float) $record->value,
                ...$this->indicators($record),
            ];
            $totals['contracts']++;
            $status = $row['status'];
            $totals['by_status'][$status] = ($totals['by_status'][$status] ?? 0) + 1;
            foreach (['renewal_due', 'expired_active', 'overdue_active', 'due_in_period', 'completed_due', 'waived_due'] as $key) {
                $totals[$key] += (int) $row[$key];
            }
            $currency = $row['currency'];
            $currencies[$currency][$status] ??= ['currency' => $currency, 'status' => $status, 'count' => 0, 'value' => 0.0];
            $currencies[$currency][$status]['count']++;
            $currencies[$currency][$status]['value'] += $row['value'];
            if ($includeRows && count($rows) < 500) {
                $rows[] = $row;
            }
        }
        $amounts = collect($currencies)->flatten(1)->map(function (array $row): array {
            $row['value'] = round($row['value'], 4);

            return $row;
        })->sortBy([['currency', 'asc'], ['status', 'asc']])->values();

        return ['as_of' => now()->toDateTimeString(), 'totals' => $totals, 'currencies' => $amounts,
            'rows' => $rows, 'truncated' => $includeRows && $totals['contracts'] > count($rows)];
    }

    public function suppliers(int $organization): Collection
    {
        return DB::table('procurement_contracts as c')->where('c.organization_id', $organization)
            ->join('parties as p', function ($join): void {
                $join->on('p.id', '=', 'c.supplier_id')->on('p.organization_id', '=', 'c.organization_id');
            })->select('p.id', 'p.name', 'p.company_name')->distinct()->orderBy('p.id')->limit(1000)->get();
    }

    /**
     * Currencies that appear on the organization's contracts.
     *
     * @return Collection<int, string>
     */
    public function currencies(int $organization): Collection
    {
        return DB::table('procurement_contracts')->where('organization_id', $organization)->distinct()->orderBy('currency')->pluck('currency');
    }
}
