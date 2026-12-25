<?php

namespace App\Queries\Finance;

use App\Services\Finance\FundsWorkspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Savings groups (جمعيات) and their contributions and payouts.
 * Groups have no model, so they are read as plain rows.
 */
class FinanceSavingsQuery
{
    public function __construct(private FundsWorkspace $workspace) {}

    public function groups(): Builder
    {
        return DB::table('finance_savings_groups')->where('organization_id', $this->workspace->id());
    }

    public function entries(): Builder
    {
        return DB::table('finance_savings_entries')->where('organization_id', $this->workspace->id());
    }

    /**
     * Every group with what was paid in and received and what is still due.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function groupBalances(): Collection
    {
        $totals = $this->entries()->whereNull('voided_at')->selectRaw('group_id, kind, sum(amount) as total')
            ->groupBy('group_id', 'kind')->get()->groupBy('group_id');

        return $this->groups()->orderByDesc('starts_on')->orderByDesc('id')->get()->map(function ($group) use ($totals): array {
            $values = ($totals->get($group->id) ?? collect())->pluck('total', 'kind');
            $paid = (float) ($values['contribution'] ?? 0);
            $received = (float) ($values['payout'] ?? 0);

            return [
                ...(array) $group,
                'paid' => round($paid, 2),
                'received' => round($received, 2),
                'remaining' => round(max(0, (float) $group->installment * (int) $group->installments - $paid), 2),
                'payout_remaining' => round(max(0, (float) $group->expected_payout - $received), 2),
                'position' => round($paid - $received, 2),
            ];
        });
    }

    public function entriesPage(?int $groupId): LengthAwarePaginator
    {
        return $this->entries()->whereNull('voided_at')
            ->when($groupId, fn ($query, $id) => $query->where('group_id', $id))
            ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(50);
    }
}
