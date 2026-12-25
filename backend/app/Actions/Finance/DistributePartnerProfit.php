<?php

namespace App\Actions\Finance;

use App\Models\FinancePartnerEntry;
use App\Models\User;
use App\Queries\Finance\FinancePartnerQuery;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FundsWorkspace;
use App\Services\Finance\LedgerPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DistributePartnerProfit
{
    public function __construct(
        private FundsWorkspace $workspace,
        private FinancePartnerQuery $partners,
        private AccountingPeriodService $periods,
        private LedgerPostingService $ledger,
    ) {}

    /**
     * Share a period's profit among the partners by their profit percentages,
     * down to the cent, as one distribution with a profit entry per partner.
     *
     * @param  array<string, mixed>  $data  validated distribution input including the confirmed flag
     * @return int the distribution id
     *
     * @throws ValidationException when shares do not total 100% or the period overlaps another distribution
     */
    public function execute(User $user, array $data): int
    {
        return DB::transaction(function () use ($user, $data): int {
            $this->workspace->lock();
            $this->periods->assertOpen($data['occurred_on']);
            $partners = $this->partners->partners()->where('profit_percent', '>', 0)->orderBy('id')->get();

            if (round((float) $partners->sum('profit_percent'), 4) !== 100.0) {
                throw ValidationException::withMessages(['amount' => ['Total profit shares must equal 100%.']]);
            }

            if ($this->partners->distributions()->whereNull('voided_at')->where('currency', $this->workspace->currency())
                ->where('period_from', '<=', $data['period_to'])->where('period_to', '>=', $data['period_from'])->exists()) {
                throw ValidationException::withMessages(['period_from' => ['An approved distribution already overlaps this profit period.']]);
            }

            unset($data['confirmed']);

            $id = DB::table('finance_partner_distributions')->insertGetId([
                ...$data, 'organization_id' => $this->workspace->id(), 'currency' => $this->workspace->currency(),
                'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $cents = (int) round((float) $data['amount'] * 100);
            $allocated = 0;
            $weight = 0.0;

            foreach ($partners as $partner) {
                $weight += (float) $partner->profit_percent;
                $target = (int) round($cents * min($weight, 100) / 100);
                $share = $target - $allocated;
                $allocated = $target;

                if ($share <= 0) {
                    continue;
                }

                $entryId = DB::table('finance_partner_entries')->insertGetId([
                    'organization_id' => $this->workspace->id(), 'partner_id' => $partner->id, 'distribution_id' => $id,
                    'kind' => 'profit_allocation', 'amount' => $share / 100, 'occurred_on' => $data['occurred_on'],
                    'currency' => $this->workspace->currency(), 'notes' => $data['notes'] ?? null,
                    'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->ledger->sync(FinancePartnerEntry::query()->findOrFail($entryId));
            }

            return $id;
        }, 3);
    }
}
