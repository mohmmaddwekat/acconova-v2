<?php

namespace App\Queries\Finance;

use App\Models\CashMovement;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Reads imported bank statement lines and the posted cash that can match them.
 * Statement lines have no model, so they are read as plain rows.
 */
class BankStatementLineQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The newest 250 lines with the given status ('all' for every status),
     * each carrying the cash movement that looks like its match, if any.
     *
     * @return Collection<int, object>
     */
    public function lines(string $status): Collection
    {
        return $this->table()
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest('transaction_date')
            ->latest('id')
            ->limit(250)
            ->get()
            ->each(function (object $line): void {
                $line->suggested_movement = $line->status === 'unmatched' ? $this->suggestedMovement($line) : null;
            });
    }

    /**
     * @return array{unmatched: int, matched: int, ignored: int}
     */
    public function counts(): array
    {
        return [
            'unmatched' => $this->table()->where('status', 'unmatched')->count(),
            'matched' => $this->table()->where('status', 'matched')->count(),
            'ignored' => $this->table()->where('status', 'ignored')->count(),
        ];
    }

    /**
     * @throws HttpException 404 when the line is not the workspace's
     */
    public function find(int $id): object
    {
        $row = $this->table()->where('id', $id)->first();

        abort_unless($row, 404);

        return $row;
    }

    public function isMatchedElsewhere(int $movementId, int $exceptLineId): bool
    {
        return $this->table()
            ->where('status', 'matched')
            ->where('matched_cash_movement_id', $movementId)
            ->where('id', '!=', $exceptLineId)
            ->exists();
    }

    public function directionOf(object $line): string
    {
        return (float) $line->amount >= 0 ? 'incoming' : 'outgoing';
    }

    /**
     * Posted cash within 30 days of the line, in its direction and currency,
     * not yet matched to another line, best amount and date fit first.
     *
     * @return EloquentCollection<int, CashMovement>
     */
    public function candidates(object $line, string $search): EloquentCollection
    {
        $date = Carbon::parse($line->transaction_date);

        return CashMovement::query()
            ->where('status', 'posted')
            ->where('direction', $this->directionOf($line))
            ->where('currency', $line->currency)
            ->whereBetween('movement_date', [$date->copy()->subDays(30)->toDateString(), $date->copy()->addDays(30)->toDateString()])
            ->whereNotIn('id', $this->matchedMovementIds())
            ->with('party:id,name,company_name')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';

                $query->where(function ($candidate) use ($like): void {
                    $candidate
                        ->where('number', 'like', $like)
                        ->orWhere('reference', 'like', $like)
                        ->orWhere('account_label', 'like', $like)
                        ->orWhereHas('party', fn ($party) => $party
                            ->where('name', 'like', $like)
                            ->orWhere('company_name', 'like', $like));
                });
            })
            ->orderByRaw('ABS(amount - ?) ASC', [abs((float) $line->amount)])
            ->orderByRaw($this->dateDistanceExpression().' ASC', [$line->transaction_date])
            ->latest('id')
            ->limit(25)
            ->get();
    }

    private function suggestedMovement(object $line): ?CashMovement
    {
        $date = Carbon::parse($line->transaction_date);

        return CashMovement::query()
            ->where('status', 'posted')
            ->whereNotIn('id', $this->matchedMovementIds())
            ->where('direction', $this->directionOf($line))
            ->where('currency', $line->currency)
            ->whereBetween('movement_date', [$date->copy()->subDays(3)->toDateString(), $date->copy()->addDays(3)->toDateString()])
            ->whereRaw('ABS(amount - ?) <= 0.0001', [abs((float) $line->amount)])
            ->orderByRaw($this->dateDistanceExpression(), [$line->transaction_date])
            ->first();
    }

    private function matchedMovementIds(): \Closure
    {
        return function ($query): void {
            $query
                ->select('matched_cash_movement_id')
                ->from('bank_statement_lines')
                ->where('organization_id', $this->tenant->id())
                ->where('status', 'matched')
                ->whereNotNull('matched_cash_movement_id');
        };
    }

    private function dateDistanceExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? 'ABS(julianday(movement_date) - julianday(?))'
            : 'ABS(DATEDIFF(movement_date, ?))';
    }

    private function table(): Builder
    {
        return DB::table('bank_statement_lines')->where('organization_id', $this->tenant->id());
    }
}
