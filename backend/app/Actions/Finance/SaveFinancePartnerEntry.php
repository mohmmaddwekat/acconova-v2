<?php

namespace App\Actions\Finance;

use App\Models\FinancePartnerEntry;
use App\Models\User;
use App\Queries\Finance\FinancePartnerQuery;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FundsWorkspace;
use App\Services\Finance\LedgerPostingService;
use Illuminate\Support\Facades\DB;

class SaveFinancePartnerEntry
{
    public function __construct(
        private FundsWorkspace $workspace,
        private FinancePartnerQuery $partners,
        private AccountingPeriodService $periods,
        private LedgerPostingService $ledger,
    ) {}

    /**
     * Record a capital or profit movement of a partner. Correcting one voids the old
     * entry and records a replacement, both posted to the ledger.
     *
     * @param  array<string, mixed>  $data  validated entry input including the confirmed flag
     * @return int the new entry id
     */
    public function execute(User $user, array $data, ?int $replacesId): int
    {
        return DB::transaction(function () use ($user, $data, $replacesId): int {
            $this->workspace->lock();
            abort_unless($this->partners->partners()->where('id', $data['partner_id'])->exists(), 404);
            $this->periods->assertOpen($data['occurred_on']);

            if ($replacesId !== null) {
                $old = $this->partners->entries()->where('id', $replacesId)->whereNull('voided_at')->whereNull('distribution_id')->first();
                abort_unless($old, 404);
                $this->periods->assertOpen($old->occurred_on);
                abort_unless($old->currency === $this->workspace->currency(), 422);
                $this->partners->entries()->where('id', $replacesId)->update(['voided_at' => now(), 'voided_by' => $user->id, 'updated_at' => now()]);
                $this->sync($replacesId);
            }

            unset($data['confirmed']);

            $id = DB::table('finance_partner_entries')->insertGetId([
                ...$data, 'organization_id' => $this->workspace->id(), 'currency' => $this->workspace->currency(),
                'replaces_id' => $replacesId, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->sync($id);

            return $id;
        }, 3);
    }

    private function sync(int $id): void
    {
        $this->ledger->sync(FinancePartnerEntry::query()->findOrFail($id));
    }
}
