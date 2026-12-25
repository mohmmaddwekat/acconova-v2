<?php

namespace App\Queries\Finance;

use App\Models\CashMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Posted cheque movements of the register, with the report's filters and totals.
 */
class ReturnedChequeQuery
{
    /**
     * The register for the given filters, ordered for the plain list or the report.
     *
     * @param  array<string, mixed>  $filters  validated register filters
     * @return Builder<CashMovement>
     */
    public function forFilters(array $filters, bool $report): Builder
    {
        $query = $this->cheques()->with('party:id,name,company_name');
        $status = $filters['status'] ?? 'all';

        if ($status === 'available') {
            $query->where(fn ($q) => $q->whereNull('check_status')->orWhereIn('check_status', ['pending', 'cleared']));
        } elseif ($status === 'returned') {
            $query->where('check_status', 'bounced');
        } elseif ($status === 'unknown') {
            $query->whereNull('check_status');
        } elseif ($status === 'overdue') {
            $query->where('check_status', 'pending')->whereDate('check_due_date', '<', today()->toDateString());
        } elseif (in_array($status, ['pending', 'cleared', 'cancelled'], true)) {
            $query->where('check_status', $status);
        }

        if (filled($filters['direction'] ?? null)) {
            $query->where('direction', $filters['direction']);
        }

        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('number', 'like', $term)->orWhere('check_number', 'like', $term)->orWhere('check_bank', 'like', $term)
                ->orWhereHas('party', fn ($party) => $party->where(fn ($names) => $names->where('name', 'like', $term)->orWhere('company_name', 'like', $term))));
        }

        if (! $report) {
            return $query->orderByDesc('movement_date')->orderByDesc('id');
        }

        $column = $this->dateColumn($filters);

        if (filled($filters['from'] ?? null)) {
            $query->whereDate($column, '>=', $filters['from']);
        }
        if (filled($filters['to'] ?? null)) {
            $query->whereDate($column, '<=', $filters['to']);
        }
        if (filled($filters['branch'] ?? null)) {
            $query->where('branch_label', $filters['branch']);
        }
        if (filled($filters['currency'] ?? null)) {
            $query->where('currency', strtoupper($filters['currency']));
        }

        return $query->orderByRaw($column.' IS NULL')->orderBy($column)->orderBy('id');
    }

    /**
     * @return Collection<int, string>
     */
    public function currencies(): Collection
    {
        return $this->cheques()->distinct()->orderBy('currency')->pluck('currency');
    }

    /**
     * @return Collection<int, string>
     */
    public function branches(): Collection
    {
        return $this->cheques()->whereNotNull('branch_label')->where('branch_label', '!=', '')
            ->distinct()->orderBy('branch_label')->pluck('branch_label');
    }

    /**
     * Count and total per currency, direction and cheque status of the filtered register.
     *
     * @param  Builder<CashMovement>  $query  the filtered register
     * @return Collection<int, array<string, mixed>>
     */
    public function summary(Builder $query): Collection
    {
        return (clone $query)->withoutEagerLoads()->reorder()
            ->selectRaw('currency, direction, check_status, count(*) as row_count, sum(amount) as total')
            ->groupBy('currency', 'direction', 'check_status')->orderBy('currency')->orderBy('direction')->orderBy('check_status')->get()
            ->map(fn (CashMovement $row): array => [
                'currency' => $row->currency,
                'direction' => $row->direction,
                'check_status' => $row->check_status,
                'row_count' => (int) $row->row_count,
                'total' => is_float($row->total) ? number_format($row->total, 4, '.', '') : (string) $row->total,
            ]);
    }

    /**
     * @return Builder<CashMovement>
     */
    private function cheques(): Builder
    {
        return CashMovement::query()->where('method', 'check')->where('status', 'posted')->whereNull('reversal_of_id');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function dateColumn(array $filters): string
    {
        return match ($filters['date_basis'] ?? 'due') {
            'movement' => 'movement_date',
            'returned' => 'check_returned_on',
            default => 'check_due_date',
        };
    }
}
