<?php

namespace App\Actions\Finance;

use App\Models\FinanceSavingsEntry;
use App\Models\User;
use App\Queries\Finance\FinanceSavingsQuery;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FundsWorkspace;
use App\Services\Finance\LedgerPostingService;
use Illuminate\Support\Facades\DB;

class VoidSavingsEntry
{
    public function __construct(
        private FundsWorkspace $workspace,
        private FinanceSavingsQuery $savings,
        private AccountingPeriodService $periods,
        private LedgerPostingService $ledger,
    ) {}

    public function execute(User $user, int $entryId): void
    {
        DB::transaction(function () use ($user, $entryId): void {
            $this->workspace->lock();
            $old = $this->savings->entries()->where('id', $entryId)->whereNull('voided_at')->first();
            abort_unless($old, 404);
            $this->periods->assertOpen($old->occurred_on);
            $this->savings->entries()->where('id', $entryId)->update(['voided_at' => now(), 'voided_by' => $user->id, 'updated_at' => now()]);
            $this->ledger->sync(FinanceSavingsEntry::query()->findOrFail($entryId));
        }, 3);
    }
}
