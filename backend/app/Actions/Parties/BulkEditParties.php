<?php

namespace App\Actions\Parties;

use App\Models\Party;
use App\Models\User;
use App\Services\Governance\BulkActionLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BulkEditParties
{
    public function __construct(private UpdateParty $updateParty, private BulkActionLog $log) {}

    /**
     * Apply the same address changes to up to 100 parties atomically and log it. Every party must exist
     * and be updatable by the user before any is changed.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $changes
     * @return int how many parties were changed
     */
    public function execute(User $user, array $ids, array $changes): int
    {
        $ids = collect($ids)->map(fn ($id): int => (int) $id)->values();
        $parties = Party::query()->whereKey($ids->all())->get()->keyBy('id');

        abort_if($parties->count() !== $ids->count(), 404);

        $ordered = $ids->map(fn (int $id): Party => $parties->get($id));
        $ordered->each(fn (Party $party) => Gate::authorize('update', $party));

        DB::transaction(function () use ($ordered, $changes, $user): void {
            foreach ($ordered as $party) {
                $this->updateParty->execute($party, $changes);
            }

            $this->log->record($user, 'party', 'bulk_edit', $ordered->count(), $ordered->pluck('id'), $changes);
        }, 3);

        return $ordered->count();
    }
}
