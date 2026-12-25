<?php

namespace App\Actions\Finance;

use App\Models\FinanceSavingsEntry;
use App\Models\User;
use App\Queries\Finance\FinanceSavingsQuery;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FundsWorkspace;
use App\Services\Finance\LedgerPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveSavingsEntry
{
    public function __construct(
        private FundsWorkspace $workspace,
        private FinanceSavingsQuery $savings,
        private AccountingPeriodService $periods,
        private LedgerPostingService $ledger,
    ) {}

    /**
     * Record a contribution to or payout from a savings group. Correcting one voids the old
     * entry and records a replacement, both posted to the ledger.
     *
     * @param  array<string, mixed>  $data  validated entry input including the confirmed flag
     * @return int the new entry id
     *
     * @throws ValidationException
     */
    public function execute(User $user, array $data, ?int $replacesId): int
    {
        return DB::transaction(function () use ($user, $data, $replacesId): int {
            $this->workspace->lock();
            $group = $this->savings->groups()->where('id', $data['group_id'])->first();
            abort_unless($group, 404);
            abort_if($group->currency !== $this->workspace->currency(), 422);

            if ($data['occurred_on'] < $group->starts_on) {
                throw ValidationException::withMessages(['occurred_on' => ['Movement cannot precede the group start.']]);
            }

            $this->periods->assertOpen($data['occurred_on']);

            $duplicate = $this->savings->entries()->whereNull('voided_at')->where('group_id', $group->id)
                ->where('kind', $data['kind'])->where('amount', $data['amount'])->where('method', $data['method'])
                ->whereDate('occurred_on', $data['occurred_on'])->where('reference', $data['reference'] ?? null)
                ->when($replacesId !== null, fn ($query) => $query->where('id', '!=', $replacesId))->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['amount' => ['Identical movement already exists. Use a distinct reference for genuinely separate payments.']]);
            }

            if ($replacesId !== null) {
                $old = $this->savings->entries()->where('id', $replacesId)->whereNull('voided_at')->first();
                abort_unless($old, 404);
                abort_unless($old->currency === $group->currency, 422);
                $this->periods->assertOpen($old->occurred_on);
                $this->savings->entries()->where('id', $replacesId)->update(['voided_at' => now(), 'voided_by' => $user->id, 'updated_at' => now()]);
                $this->ledger->sync(FinanceSavingsEntry::query()->findOrFail($replacesId));
            }

            unset($data['confirmed']);

            $id = DB::table('finance_savings_entries')->insertGetId([
                ...$data, 'organization_id' => $this->workspace->id(), 'currency' => $group->currency,
                'replaces_id' => $replacesId, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->ledger->sync(FinanceSavingsEntry::query()->findOrFail($id));

            return $id;
        }, 3);
    }
}
