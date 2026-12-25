<?php

namespace App\Services\Governance;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * The history of bulk actions shown in the Bulk Action History screen.
 */
class BulkActionLog
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @param  iterable<int|string>  $recordIds
     * @param  array<string, mixed>|null  $changes  the fields changed by a bulk edit
     */
    public function record(User $user, string $entityType, string $action, int $recordCount, iterable $recordIds, ?array $changes = null): void
    {
        DB::table('bulk_action_history')->insert([
            'organization_id' => $this->tenant->id(),
            'user_id' => $user->id,
            'entity_type' => $entityType,
            'action' => $action,
            'record_count' => $recordCount,
            'record_ids' => json_encode(collect($recordIds)->map(fn ($id): int => (int) $id)->values()->all(), JSON_THROW_ON_ERROR),
            'changes' => $changes === null ? null : json_encode($changes, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
