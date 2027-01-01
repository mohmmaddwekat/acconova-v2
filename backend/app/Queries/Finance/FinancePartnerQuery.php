<?php

namespace App\Queries\Finance;

use App\Services\Finance\FundsWorkspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Partners, their capital and profit movements and profit distributions.
 * Partners and distributions have no models, so they are read as plain rows.
 */
class FinancePartnerQuery
{
    public function __construct(private FundsWorkspace $workspace) {}

    public function partners(): Builder
    {
        return DB::table('finance_partners')->where('organization_id', $this->workspace->id());
    }

    public function entries(): Builder
    {
        return DB::table('finance_partner_entries')->where('organization_id', $this->workspace->id());
    }

    public function distributions(): Builder
    {
        return DB::table('finance_partner_distributions')->where('organization_id', $this->workspace->id());
    }

    /**
     * Each partner's capital, profit share, what was paid out and drawn, up to a date.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function partnerBalances(string $to): Collection
    {
        $totals = $this->entries()->whereNull('voided_at')->where('currency', $this->workspace->currency())
            ->whereDate('occurred_on', '<=', $to)
            ->selectRaw('partner_id, kind, sum(amount) as total')->groupBy('partner_id', 'kind')->get()->groupBy('partner_id');

        return $this->partners()->orderBy('id')->get()->map(function ($partner) use ($totals): array {
            $values = ($totals->get($partner->id) ?? collect())->pluck('total', 'kind');
            $profit = (float) ($values['profit_allocation'] ?? 0);
            $paid = (float) ($values['profit_payment'] ?? 0);
            $draws = (float) ($values['draw'] ?? 0) - (float) ($values['draw_return'] ?? 0);

            return [
                ...(array) $partner,
                'capital' => round((float) ($values['capital_deposit'] ?? 0) - (float) ($values['capital_return'] ?? 0), 2),
                'profit' => round($profit, 2),
                'paid' => round($paid, 2),
                'draws' => round($draws, 2),
                'remaining' => round($profit - $paid - $draws, 2),
            ];
        });
    }

    /**
     * Movements of the period, newest first, 50 per page.
     */
    public function periodEntries(string $from, string $to, ?int $partnerId): LengthAwarePaginator
    {
        return $this->periodScope($from, $to, $partnerId)->orderByDesc('occurred_on')->orderByDesc('id')->paginate(50);
    }

    /**
     * @return array{capital: float, profit: float, paid: float, draws: float}
     */
    public function periodTotals(string $from, string $to, ?int $partnerId): array
    {
        $totals = $this->periodScope($from, $to, $partnerId)->selectRaw('kind, sum(amount) as total')->groupBy('kind')->pluck('total', 'kind');

        return [
            'capital' => round((float) ($totals['capital_deposit'] ?? 0) - (float) ($totals['capital_return'] ?? 0), 2),
            'profit' => round((float) ($totals['profit_allocation'] ?? 0), 2),
            'paid' => round((float) ($totals['profit_payment'] ?? 0), 2),
            'draws' => round((float) ($totals['draw'] ?? 0) - (float) ($totals['draw_return'] ?? 0), 2),
        ];
    }

    public function movementsBefore(string $from, ?int $partnerId): int
    {
        return $this->entries()->where('currency', $this->workspace->currency())->whereNull('voided_at')
            ->whereDate('occurred_on', '<', $from)
            ->when($partnerId, fn ($query, $id) => $query->where('partner_id', $id))->count();
    }

    public function distributionsPage(): LengthAwarePaginator
    {
        return $this->distributions()->where('currency', $this->workspace->currency())->whereNull('voided_at')
            ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(20, ['*'], 'distribution_page');
    }

    private function periodScope(string $from, string $to, ?int $partnerId): Builder
    {
        return $this->entries()->where('currency', $this->workspace->currency())->whereNull('voided_at')
            ->whereDate('occurred_on', '>=', $from)
            ->whereDate('occurred_on', '<=', $to)
            ->when($partnerId, fn ($query, $id) => $query->where('partner_id', $id));
    }
}
