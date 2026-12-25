<?php

namespace App\Actions\Finance;

use App\Queries\Finance\FinanceSavingsQuery;
use App\Services\Finance\FundsWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveSavingsGroup
{
    public function __construct(
        private FundsWorkspace $workspace,
        private FinanceSavingsQuery $savings,
    ) {}

    /**
     * Start a savings group (جمعية) or change one. A group cannot start after a movement it already has.
     *
     * @param  array<string, mixed>  $data  validated group input
     * @return int the group id
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?int $groupId): int
    {
        return DB::transaction(function () use ($groupId, $data): int {
            $this->workspace->lock();

            if ($groupId !== null) {
                abort_unless($this->savings->groups()->where('id', $groupId)->exists(), 404);

                if ($this->savings->entries()->where('group_id', $groupId)->whereNull('voided_at')->whereDate('occurred_on', '<', $data['starts_on'])->exists()) {
                    throw ValidationException::withMessages(['starts_on' => ['Start date cannot be after an existing movement.']]);
                }

                $this->savings->groups()->where('id', $groupId)->update([...$data, 'updated_at' => now()]);

                return $groupId;
            }

            return DB::table('finance_savings_groups')->insertGetId([...$data, 'organization_id' => $this->workspace->id(), 'currency' => $this->workspace->currency(), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }
}
