<?php

namespace App\Actions\Finance;

use App\Models\FinancePartnerEntry;
use App\Models\User;
use App\Queries\Finance\FinancePartnerQuery;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FundsWorkspace;
use App\Services\Finance\LedgerPostingService;
use Illuminate\Support\Facades\DB;

class VoidFinancePartnerEntry
{
    public function __construct(
        private FundsWorkspace $workspace,
        private FinancePartnerQuery $partners,
        private AccountingPeriodService $periods,
        private LedgerPostingService $ledger,
    ) {}

    /**
     * Void a movement that was not created by a profit distribution.
     */
    public function execute(User $user, int $entryId): void
    {
        DB::transaction(function () use ($user, $entryId): void {
            $this->workspace->lock();
            $old = $this->partners->entries()->where('id', $entryId)->whereNull('voided_at')->whereNull('distribution_id')->first();
            abort_unless($old, 404);
            $this->periods->assertOpen($old->occurred_on);
            $this->partners->entries()->where('id', $entryId)->update(['voided_at' => now(), 'voided_by' => $user->id, 'updated_at' => now()]);
            $this->ledger->sync(FinancePartnerEntry::query()->findOrFail($entryId));
        }, 3);
    }
}
