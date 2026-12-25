<?php

namespace App\Actions\Finance;

use App\Models\FinancePartnerEntry;
use App\Models\User;
use App\Queries\Finance\FinancePartnerQuery;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FundsWorkspace;
use App\Services\Finance\LedgerPostingService;
use Illuminate\Support\Facades\DB;

class VoidPartnerDistribution
{
    public function __construct(
        private FundsWorkspace $workspace,
        private FinancePartnerQuery $partners,
        private AccountingPeriodService $periods,
        private LedgerPostingService $ledger,
    ) {}

    /**
     * Void a profit distribution together with the entries it created.
     */
    public function execute(User $user, int $distributionId): void
    {
        DB::transaction(function () use ($user, $distributionId): void {
            $this->workspace->lock();
            $old = $this->partners->distributions()->where('id', $distributionId)->whereNull('voided_at')->first();
            abort_unless($old, 404);
            $this->periods->assertOpen($old->occurred_on);

            $void = ['voided_at' => now(), 'voided_by' => $user->id, 'updated_at' => now()];
            $this->partners->distributions()->where('id', $distributionId)->update($void);
            $entries = $this->partners->entries()->where('distribution_id', $distributionId)->whereNull('voided_at')->pluck('id');
            $this->partners->entries()->where('distribution_id', $distributionId)->update($void);

            foreach ($entries as $id) {
                $this->ledger->sync(FinancePartnerEntry::query()->findOrFail((int) $id));
            }
        }, 3);
    }
}
